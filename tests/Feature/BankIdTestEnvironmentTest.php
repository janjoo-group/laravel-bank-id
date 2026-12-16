<?php

namespace Jgroup\BankID\Tests\Feature;

use Illuminate\Support\Facades\Http;
use Jgroup\BankID\Client\BankIdClient;
use Jgroup\BankID\Client\Exceptions\BankIdRequestException;
use Jgroup\BankID\Data\AuthRequest;
use Jgroup\BankID\Data\SignRequest;
use Jgroup\BankID\Enums\OrderStatus;
use Jgroup\BankID\Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Against BankID's own test environment, with the test certificate in this package. CI leaves
 * these out: run them with --group bankid-test-environment.
 */
#[Group('bankid-test-environment')]
class BankIdTestEnvironmentTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Http::allowStrayRequests();
    }

    public function test_an_identification_can_be_started_collected_and_cancelled(): void
    {
        $client = BankIdClient::fromConfig('test');

        $order = $client->auth(new AuthRequest('192.0.2.10', returnUrl: 'https://example.com/login#nonce=1', returnRisk: true, web: ['referringDomain' => 'example.com', 'userAgent' => 'Test', 'deviceIdentifier' => 'test-device']));
        $collected = $client->collect($order->orderRef);
        $client->cancel($order->orderRef);

        $this->assertSame($order->orderRef, $collected->orderRef);
        $this->assertSame(OrderStatus::Pending, $collected->status);
        $this->assertSame('outstandingTransaction', $collected->hintCode);
    }

    public function test_a_signing_can_be_started_and_cancelled(): void
    {
        $client = BankIdClient::fromConfig('test');

        $order = $client->sign(new SignRequest('192.0.2.10', 'Jag godkänner avtalet', userNonVisibleData: 'hash', requirement: ['personalNumber' => '191212121212', 'pinCode' => true]));
        $client->cancel($order->orderRef);

        $this->expectException(BankIdRequestException::class);
        $client->cancel('00000000-0000-0000-0000-000000000000');
    }
}
