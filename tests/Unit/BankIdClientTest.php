<?php

namespace Jgroup\BankID\Tests;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Jgroup\BankID\Client\BankIdClient;
use Jgroup\BankID\Client\Exceptions\BankIdRequestException;
use Jgroup\BankID\Client\Exceptions\BankIdUnavailableException;
use Jgroup\BankID\RpApi\Models\AuthRequest;
use Jgroup\BankID\RpApi\Models\SignRequest;

class BankIdClientTest extends TestCase
{
    private const BASE_URL = 'https://bankid.test/rp/v6.0';

    private function client(): BankIdClient
    {
        Http::preventStrayRequests();

        return new BankIdClient(self::BASE_URL);
    }

    public function test_auth_returns_the_started_transaction()
    {
        $client = $this->client();
        Http::fake([self::BASE_URL.'/auth' => Http::response([
            'orderRef' => 'order-1',
            'autoStartToken' => 'auto-1',
            'qrStartToken' => 'qr-token',
            'qrStartSecret' => 'qr-secret',
        ])]);

        $transaction = $client->auth(new AuthRequest('192.0.2.10'));

        $this->assertSame('order-1', $transaction->getOrderRef());
        $this->assertSame('auto-1', $transaction->getAutoStartToken());
        $this->assertSame('qr-token', $transaction->getQrStartToken());
        $this->assertSame('qr-secret', $transaction->getQrStartSecret());
        Http::assertSent(fn (Request $request): bool => $request->url() === self::BASE_URL.'/auth'
            && $request['endUserIp'] === '192.0.2.10');
    }

    public function test_sign_sends_the_requirement()
    {
        $client = $this->client();
        Http::fake([self::BASE_URL.'/sign' => Http::response(['orderRef' => 'order-2', 'autoStartToken' => 'a', 'qrStartToken' => 'q', 'qrStartSecret' => 's'])]);
        $request = new SignRequest('192.0.2.10', 'Jag godkänner avtalet');
        $request->setRequirement(['personalNumber' => '190000000000']);

        $client->sign($request);

        Http::assertSent(fn (Request $request): bool => $request['requirement'] === ['personalNumber' => '190000000000']
            && base64_decode($request['userVisibleData']) === 'Jag godkänner avtalet');
    }

    public function test_collect_accepts_an_order_reference()
    {
        $client = $this->client();
        Http::fake([self::BASE_URL.'/collect' => Http::response(['orderRef' => 'order-1', 'status' => 'pending', 'hintCode' => 'outstandingTransaction'])]);

        $response = $client->collect('order-1');

        $this->assertSame('pending', $response->getStatus());
        $this->assertSame('outstandingTransaction', $response->getHintCode());
        Http::assertSent(fn (Request $request): bool => $request['orderRef'] === 'order-1');
    }

    public function test_rejected_request_throws_with_bankid_error_code()
    {
        $client = $this->client();
        Http::fake([self::BASE_URL.'/auth' => Http::response(['errorCode' => 'alreadyInProgress', 'details' => 'Order already in progress for pno'], 400)]);

        try {
            $client->auth(new AuthRequest('192.0.2.10'));
            $this->fail('Expected a BankIdRequestException.');
        } catch (BankIdRequestException $exception) {
            $this->assertSame('alreadyInProgress', $exception->errorCode);
            $this->assertSame('Order already in progress for pno', $exception->details);
            $this->assertSame(400, $exception->httpStatus);
        }
    }

    public function test_maintenance_is_reported_as_unavailable()
    {
        $client = $this->client();
        Http::fake([self::BASE_URL.'/collect' => Http::response(['errorCode' => 'maintenance', 'details' => ''], 503)]);

        $this->expectException(BankIdUnavailableException::class);

        $client->collect('order-1');
    }

    public function test_unreachable_bankid_is_reported_as_unavailable()
    {
        $client = $this->client();
        Http::fake([self::BASE_URL.'/cancel' => Http::failedConnection()]);

        $this->expectException(BankIdUnavailableException::class);

        $client->cancel('order-1');
    }

    public function test_invalid_response_body_is_reported_as_unavailable()
    {
        $client = $this->client();
        Http::fake([self::BASE_URL.'/collect' => Http::response('<html>proxy error</html>', 200)]);

        $this->expectException(BankIdUnavailableException::class);

        $client->collect('order-1');
    }

    public function test_from_config_can_use_another_relying_party_certificate()
    {
        $client = BankIdClient::fromConfig('test', '/tenants/acme/cert.pem', '/tenants/acme/key.pem');

        $this->assertSame(['cert' => '/tenants/acme/cert.pem', 'ssl_key' => '/tenants/acme/key.pem'], $client->certificatePaths());
    }
}
