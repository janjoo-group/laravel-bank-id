<?php

namespace Jgroup\BankID\Tests\Feature;

use Jgroup\BankID\Client\Exceptions\BankIdRequestException;
use Jgroup\BankID\Data\AuthRequest;
use Jgroup\BankID\Data\SignRequest;
use Jgroup\BankID\Enums\OrderStatus;
use Jgroup\BankID\Facades\BankID;
use Jgroup\BankID\Service\BankIDService;
use Jgroup\BankID\Tests\TestCase;
use PHPUnit\Framework\AssertionFailedError;

class FakeBankIdClientTest extends TestCase
{
    public function test_an_order_waits_until_the_test_says_how_it_ends(): void
    {
        $bankId = BankID::fake();
        BankID::sign('192.0.2.10', 'Avtal', userNonVisibleData: 'hash');

        $this->assertNotNull(BankID::collect()->qrCode);

        $bankId->waitWith('userSign');
        $this->travel(2)->seconds();
        $this->assertSame('userSign', BankID::collect()->hintCode);

        $bankId->completeAs('191212121212', 'Tolvan Tolvansson');
        $this->travel(2)->seconds();
        $result = BankID::collect()->completionData;

        $this->assertSame('Tolvansson', $result?->user->surname);
        $this->assertSame('Avtal', $result->digitalSignature()->userVisibleData);
        $this->assertSame('hash', $result->digitalSignature()->userNonVisibleData);
        $this->assertSame('Signing', $result->digitalSignature()->usage);
    }

    public function test_an_order_can_fail(): void
    {
        BankID::fake()->failWith('userCancel');
        BankID::auth('192.0.2.10');

        $response = BankID::collect();

        $this->assertSame(OrderStatus::Failed, $response->status);
        $this->assertSame('userCancel', $response->hintCode);
    }

    public function test_an_outcome_is_used_for_one_order_only(): void
    {
        BankID::fake()->completeAs('191212121212', 'Tolvan Tolvansson');
        BankID::auth('192.0.2.10');
        BankID::collect();

        BankID::auth('192.0.2.10');

        $this->assertFalse(BankID::collect()->isComplete());
    }

    public function test_the_next_order_can_be_refused(): void
    {
        BankID::fake()->refuseWith();

        $this->expectException(BankIdRequestException::class);

        BankID::auth('192.0.2.10');
    }

    public function test_a_test_in_another_process_can_decide_the_outcome_through_the_cache(): void
    {
        BankID::fake();
        BankID::auth('192.0.2.10');

        BankID::fake()->completeAs('191212121212', 'Tolvan Tolvansson');

        $this->assertTrue(BankID::collect()->isComplete());
    }

    public function test_it_also_replaces_the_injected_service_and_its_other_certificates(): void
    {
        $bankId = BankID::fake();

        $this->app?->make(BankIDService::class)->withCertificate('/no/cert.pem', '/no/key.pem')->auth('192.0.2.10');

        $bankId->assertStarted();
    }

    public function test_it_knows_which_orders_were_started_and_cancelled(): void
    {
        $bankId = BankID::fake();
        $bankId->assertNothingStarted();

        BankID::sign('192.0.2.10', 'Avtal');
        BankID::cancel();

        $bankId->assertStarted(fn (AuthRequest|SignRequest $request): bool => $request->userVisibleData === 'Avtal');
        $bankId->assertCancelled();
        $this->expectException(AssertionFailedError::class);
        $bankId->assertStarted(fn (AuthRequest|SignRequest $request): bool => $request->userVisibleData === 'Något annat');
    }
}
