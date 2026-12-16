<?php

namespace Jgroup\BankID\Tests\Feature;

use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Jgroup\BankID\Client\Exceptions\BankIdRequestException;
use Jgroup\BankID\Facades\BankID;
use Jgroup\BankID\Http\CancelResponse;
use Jgroup\BankID\Http\CollectResponse;
use Jgroup\BankID\Http\TransactionResponse;
use Jgroup\BankID\Tests\Concerns\FakesBankIdApi;
use Jgroup\BankID\Tests\TestCase;
use Mockery\MockInterface;
use Psr\Log\LoggerInterface;

/**
 * The routes of the readme, answering what <jgroup-bank-id> reads.
 */
class RoutesTest extends TestCase
{
    use FakesBankIdApi;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware('web')->group(function (): void {
            Route::post('/start', fn (): TransactionResponse => BankID::auth('192.0.2.10'));
            Route::post('/collect', fn (): CollectResponse => BankID::collect());
            Route::post('/refuse', fn (): CollectResponse => BankID::collect()->withData(['error' => 'unknown_user', 'status' => 'ignored']));
            Route::post('/cancel', fn (): CancelResponse => BankID::cancel());
        });
    }

    public function test_an_order_from_start_to_result(): void
    {
        $bankId = BankID::fake();

        $id = $this->postJson('/start')->assertOk()->assertJsonStructure(['transactionId', 'autoStartToken'])->json('transactionId');
        $this->postJson('/collect')->assertOk()
            ->assertJsonPath('transactionId', $id)
            ->assertJsonPath('status', 'pending')
            ->assertJsonPath('hintCode', 'outstandingTransaction')
            ->assertJsonStructure(['qrCode']);

        $bankId->completeAs('191212121212', 'Tolvan Tolvansson');
        $this->travel(2)->seconds();

        $this->postJson('/collect')->assertOk()->assertExactJson([
            'transactionId' => $id,
            'status' => 'complete',
            'completionResponse' => ['name' => 'Tolvan Tolvansson', 'personalNumber' => '19121212-XXXX'],
        ]);
    }

    public function test_the_application_can_add_an_error_but_not_replace_the_state(): void
    {
        BankID::fake()->completeAs('191212121212', 'Tolvan Tolvansson');
        $this->postJson('/start');

        $this->postJson('/refuse')->assertOk()->assertJsonPath('error', 'unknown_user')->assertJsonPath('status', 'complete');
    }

    public function test_cancelling_twice_is_not_an_error(): void
    {
        BankID::fake();
        $this->postJson('/start');

        $this->postJson('/cancel')->assertOk();
        $this->postJson('/cancel')->assertOk();
    }

    public function test_a_collect_without_an_order_is_not_found(): void
    {
        Exceptions::fake();

        $this->postJson('/collect')->assertNotFound()->assertJsonPath('error', 'noTransaction');

        Exceptions::assertNothingReported();
    }

    public function test_the_user_is_told_about_another_ongoing_order_and_it_is_not_reported(): void
    {
        $this->app?->setLocale('sv');
        $handled = $this->spyOnLog();
        BankID::fake()->refuseWith('alreadyInProgress');

        $this->postJson('/start')->assertConflict()->assertExactJson([
            'message' => 'En identifiering eller underskrift för det här personnumret är redan påbörjad. Försök igen.',
            'error' => 'alreadyInProgress',
        ]);

        $handled->shouldNotHaveReceived('error');
    }

    public function test_a_mistake_of_ours_is_reported_and_bankids_details_stay_on_the_server(): void
    {
        $log = $this->spyOnLog();
        Http::fake([self::BANKID.'/auth' => Http::response(['errorCode' => 'invalidParameters', 'details' => 'Invalid endUserIp'], 400)]);

        $this->postJson('/start')->assertStatus(502)->assertExactJson([
            'message' => 'Something went wrong on our side. Please try again later.',
            'error' => 'invalidParameters',
        ]);

        $log->shouldHaveReceived('error')->withArgs(fn (string $message, array $context): bool => $context['exception'] instanceof BankIdRequestException);
    }

    public function test_bankid_being_down_is_a_service_unavailable(): void
    {
        Http::fake([self::BANKID.'/auth' => Http::response(['errorCode' => 'maintenance', 'details' => ''], 503)]);

        $this->postJson('/start')->assertServiceUnavailable()->assertJsonPath('error', 'maintenance');
    }

    public function test_bankid_being_unreachable_has_an_error_code_too(): void
    {
        Http::fake([self::BANKID.'/auth' => Http::failedConnection()]);

        $this->postJson('/start')->assertServiceUnavailable()->assertExactJson([
            'message' => 'BankID is not responding right now. Please try again later.',
            'error' => 'unavailable',
        ]);
    }

    private function spyOnLog(): MockInterface
    {
        return $this->spy(LoggerInterface::class);
    }
}
