<?php

namespace Jgroup\BankID\Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Jgroup\BankID\Client\Exceptions\BankIdRequestException;
use Jgroup\BankID\Client\Exceptions\BankIdUnavailableException;
use Jgroup\BankID\Data\AuthRequest;
use Jgroup\BankID\Enums\OrderStatus;
use Jgroup\BankID\Enums\UserVisibleDataFormat;
use Jgroup\BankID\Facades\BankID;
use Jgroup\BankID\Service\BankIDService;
use Jgroup\BankID\Service\NoTransactionException;
use Jgroup\BankID\Tests\Concerns\FakesBankIdApi;
use Jgroup\BankID\Tests\TestCase;
use PHPUnit\Framework\Attributes\TestWith;

class BankIDServiceTest extends TestCase
{
    use FakesBankIdApi;

    /**
     * @param  mixed  ...$collects  BankID's answers to collect, in order
     */
    private function fakeBankId(mixed ...$collects): void
    {
        Http::fake([
            self::BANKID.'/auth' => Http::response($this->startedOrder()),
            self::BANKID.'/sign' => Http::response($this->startedOrder()),
            self::BANKID.'/cancel' => Http::response('{}'),
            self::BANKID.'/collect' => Http::sequence($collects),
        ]);
    }

    private function assertCollects(int $count): void
    {
        $this->assertCount($count, Http::recorded(fn (Request $request): bool => str_ends_with($request->url(), '/collect')));
    }

    public function test_auth_starts_a_transaction(): void
    {
        $this->fakeBankId();

        $response = BankID::auth('192.0.2.10', returnUrl: 'https://example.com/login#nonce=1');

        $transaction = BankID::transaction();
        $this->assertNotNull($transaction);
        $this->assertTrue($transaction->isAuth());
        $this->assertSame('order-1', $transaction->order->orderRef);
        $this->assertSame(['transactionId' => $transaction->id, 'autoStartToken' => 'auto-1'], $response->toArray());
        Http::assertSent(fn (Request $request): bool => $request->data() === ['endUserIp' => '192.0.2.10', 'returnUrl' => 'https://example.com/login#nonce=1']);
    }

    public function test_sign_starts_a_transaction(): void
    {
        $this->fakeBankId();

        BankID::sign('192.0.2.10', '# Avtal', UserVisibleDataFormat::SimpleMarkdownV1, 'hash', ['personalNumber' => '191212121212']);

        $this->assertTrue(BankID::transaction()?->isSign());
        Http::assertSent(fn (Request $request): bool => $request->url() === self::BANKID.'/sign' && $request->data() === [
            'endUserIp' => '192.0.2.10',
            'userVisibleData' => base64_encode('# Avtal'),
            'userVisibleDataFormat' => 'simpleMarkdownV1',
            'userNonVisibleData' => base64_encode('hash'),
            'requirement' => ['personalNumber' => '191212121212'],
        ]);
    }

    public function test_start_takes_bankids_other_options(): void
    {
        $this->fakeBankId();

        BankID::start(new AuthRequest('192.0.2.10', returnRisk: true));

        Http::assertSent(fn (Request $request): bool => $request['returnRisk'] === true);
    }

    public function test_nothing_is_kept_when_bankid_refuses_the_order(): void
    {
        Http::fake([self::BANKID.'/auth' => Http::response(['errorCode' => 'alreadyInProgress', 'details' => ''], 400)]);

        try {
            BankID::auth('192.0.2.10');
            $this->fail('Expected a BankIdRequestException.');
        } catch (BankIdRequestException $exception) {
            $this->assertTrue($exception->isAlreadyInProgress());
            $this->assertNull(BankID::transaction());
        }
    }

    public function test_starting_again_cancels_the_order_that_was_open(): void
    {
        $this->fakeBankId();
        $first = BankID::auth('192.0.2.10')->transaction;

        $second = BankID::auth('192.0.2.10')->transaction;

        $this->assertNotSame($first->id, $second->id);
        Http::assertSentInOrder([
            fn (Request $request): bool => str_ends_with($request->url(), '/auth'),
            fn (Request $request): bool => str_ends_with($request->url(), '/cancel'),
            fn (Request $request): bool => str_ends_with($request->url(), '/auth'),
        ]);
    }

    public function test_starting_again_does_not_cancel_a_finished_order(): void
    {
        $this->fakeBankId($this->completedOrder());
        BankID::auth('192.0.2.10');
        BankID::collect();

        BankID::auth('192.0.2.10');

        Http::assertNotSent(fn (Request $request): bool => str_ends_with($request->url(), '/cancel'));
    }

    public function test_the_qr_code_moves_every_second_while_bankid_is_asked_every_other(): void
    {
        $this->freezeSecond();
        $this->fakeBankId($this->pendingOrder(), $this->pendingOrder());
        BankID::auth('192.0.2.10');

        $codes = [BankID::collect()->qrCode];
        $this->travel(1)->seconds();
        $codes[] = BankID::collect()->qrCode;
        $this->assertCollects(1);
        $this->travel(1)->seconds();
        $codes[] = BankID::collect()->qrCode;

        $this->assertCollects(2);
        $this->assertSame(
            array_map(fn (int $second): string => "bankid.qr-token.{$second}.".hash_hmac('sha256', (string) $second, 'qr-secret'), [0, 1, 2]),
            $codes,
        );
    }

    public function test_there_is_no_qr_code_once_the_user_has_opened_the_order(): void
    {
        $this->fakeBankId($this->pendingOrder('userSign'));
        BankID::auth('192.0.2.10');

        $response = BankID::collect();

        $this->assertSame(OrderStatus::Pending, $response->status);
        $this->assertSame('userSign', $response->hintCode);
        $this->assertNull($response->qrCode);
    }

    public function test_a_complete_order_has_the_whole_result_but_the_browser_gets_a_masked_personal_number(): void
    {
        $this->fakeBankId($this->completedOrder());
        $transactionId = BankID::sign('192.0.2.10', 'signeringstext')->transaction->id;

        $response = BankID::collect();

        $this->assertTrue($response->isComplete());
        $this->assertSame('191212121212', $response->completionData?->user->personalNumber);
        $this->assertSame('signeringstext', $response->completionData->digitalSignature()->userVisibleData);
        $this->assertSame([
            'transactionId' => $transactionId,
            'status' => 'complete',
            'completionResponse' => ['name' => 'Tolvan Tolvansson', 'personalNumber' => '19121212-XXXX'],
        ], $response->toArray());
    }

    public function test_a_finished_order_is_collected_only_once_and_stays_until_it_is_forgotten(): void
    {
        $this->fakeBankId($this->completedOrder());
        BankID::auth('192.0.2.10');
        BankID::collect();
        $this->travel(5)->seconds();

        $this->assertTrue(BankID::collect()->isComplete());
        $this->assertCollects(1);

        BankID::forget();
        $this->assertNull(BankID::transaction());
    }

    public function test_a_failed_order_says_why(): void
    {
        $this->fakeBankId(['orderRef' => 'order-1', 'status' => 'failed', 'hintCode' => 'userCancel']);
        BankID::auth('192.0.2.10');

        $response = BankID::collect();

        $this->assertSame(OrderStatus::Failed, $response->status);
        $this->assertSame('userCancel', $response->hintCode);
        $this->assertNull($response->qrCode);
    }

    public function test_the_order_survives_bankid_being_briefly_unavailable(): void
    {
        $this->fakeBankId(
            Http::response(['errorCode' => 'maintenance', 'details' => ''], 503),
            $this->pendingOrder('userSign'),
            Http::failedConnection(),
            $this->completedOrder(),
        );
        BankID::auth('192.0.2.10');

        $states = [];
        foreach (range(1, 4) as $ignored) {
            $response = BankID::collect();
            $states[] = [$response->status, $response->hintCode];
            $this->travel(2)->seconds();
        }

        $this->assertSame([
            [OrderStatus::Pending, 'outstandingTransaction'],
            [OrderStatus::Pending, 'userSign'],
            [OrderStatus::Pending, 'userSign'],
            [OrderStatus::Complete, null],
        ], $states);
    }

    public function test_waiting_for_bankid_ends_when_the_order_no_longer_can_exist(): void
    {
        $this->fakeBankId(Http::response(['errorCode' => 'maintenance', 'details' => ''], 503));
        BankID::auth('192.0.2.10');
        $this->travel(6)->minutes();

        $this->expectException(BankIdUnavailableException::class);

        BankID::collect();
    }

    public function test_an_order_bankid_does_not_know_is_forgotten(): void
    {
        $this->fakeBankId(Http::response(['errorCode' => 'invalidParameters', 'details' => 'No such order'], 400));
        BankID::auth('192.0.2.10');

        try {
            BankID::collect();
            $this->fail('Expected a BankIdRequestException.');
        } catch (BankIdRequestException) {
            $this->assertNull(BankID::transaction());
        }
    }

    public function test_there_is_nothing_to_collect_without_a_transaction(): void
    {
        $this->expectException(NoTransactionException::class);

        BankID::collect();
    }

    public function test_cancel_cancels_the_order(): void
    {
        $this->fakeBankId();
        BankID::auth('192.0.2.10');

        $this->assertTrue(BankID::cancel()->wasCancelled);
        $this->assertNull(BankID::transaction());
        Http::assertSent(fn (Request $request): bool => $request->url() === self::BANKID.'/cancel' && $request['orderRef'] === 'order-1');
    }

    public function test_a_cancelled_order_is_forgotten_even_if_bankid_could_not_cancel_it(): void
    {
        Http::fake([
            self::BANKID.'/auth' => Http::response($this->startedOrder()),
            self::BANKID.'/cancel' => Http::response(['errorCode' => 'invalidParameters', 'details' => ''], 400),
        ]);
        BankID::auth('192.0.2.10');

        $this->assertFalse(BankID::cancel()->wasCancelled);
        $this->assertNull(BankID::transaction());
    }

    public function test_another_certificate_shares_the_transaction(): void
    {
        $certificates = [];
        Http::fake(function (Request $request, array $options) use (&$certificates) {
            $certificates[] = $options['cert'];

            return Http::response($this->startedOrder());
        });

        BankID::withCertificate(__FILE__, __FILE__)->auth('192.0.2.10');

        $this->assertSame([__FILE__], $certificates);
        $this->assertNotNull($this->app?->make(BankIDService::class)->transaction());
    }

    public function test_completed_orders_are_logged_only_when_a_channel_is_configured(): void
    {
        $this->fakeBankId($this->completedOrder(), $this->completedOrder());
        Log::shouldReceive('channel')->once()->with('audit')->andReturnSelf();
        Log::shouldReceive('info')->once()->withArgs(fn (string $message, array $context): bool => $context['completionData']['user']['personalNumber'] === '191212121212');

        BankID::auth('192.0.2.10');
        BankID::collect();

        config(['bankid.completion_log_channel' => 'audit']);
        BankID::clearResolvedInstances();
        BankID::auth('192.0.2.10');
        BankID::collect();
    }

    #[TestWith(['json'])]
    #[TestWith(['php'])]
    public function test_the_transaction_survives_the_session_being_saved(string $serialization): void
    {
        config(['session.driver' => 'file', 'session.files' => sys_get_temp_dir(), 'session.serialization' => $serialization]);
        $session = $this->app?->make('session')->driver();
        $session->start();
        $this->fakeBankId($this->completedOrder());
        BankID::auth('192.0.2.10');
        BankID::collect();
        $before = BankID::transaction();

        $session->save();
        $session->start();

        $this->assertNotNull($before);
        $this->assertEquals($before->toArray(), BankID::transaction()?->toArray());
    }
}
