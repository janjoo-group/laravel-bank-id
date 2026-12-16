<?php

namespace Jgroup\BankID\Tests\Feature;

use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Jgroup\BankID\Client\BankIdClient;
use Jgroup\BankID\Client\Exceptions\BankIdException;
use Jgroup\BankID\Client\Exceptions\BankIdRequestException;
use Jgroup\BankID\Client\Exceptions\BankIdUnavailableException;
use Jgroup\BankID\Data\AuthRequest;
use Jgroup\BankID\Data\SignRequest;
use Jgroup\BankID\Enums\OrderStatus;
use Jgroup\BankID\Enums\Risk;
use Jgroup\BankID\Tests\Concerns\FakesBankIdApi;
use Jgroup\BankID\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;

class BankIdClientTest extends TestCase
{
    use FakesBankIdApi;

    private function client(): BankIdClient
    {
        return BankIdClient::fromConfig('test');
    }

    public function test_auth_starts_an_order(): void
    {
        Http::fake([self::BANKID.'/auth' => Http::response($this->startedOrder())]);

        $order = $this->client()->auth(new AuthRequest('192.0.2.10'));

        $this->assertSame($this->startedOrder(), $order->toArray());
        Http::assertSent(fn (Request $request): bool => $request->data() === ['endUserIp' => '192.0.2.10']);
    }

    public function test_sign_starts_an_order_with_the_text_and_requirement(): void
    {
        Http::fake([self::BANKID.'/sign' => Http::response($this->startedOrder())]);

        $this->client()->sign(new SignRequest('192.0.2.10', 'Avtal', requirement: ['personalNumber' => '191212121212']));

        Http::assertSent(fn (Request $request): bool => $request['userVisibleData'] === base64_encode('Avtal')
            && $request['requirement'] === ['personalNumber' => '191212121212']);
    }

    public function test_collect_returns_a_pending_order(): void
    {
        Http::fake([self::BANKID.'/collect' => Http::response($this->pendingOrder('userSign'))]);

        $order = $this->client()->collect('order-1');

        $this->assertSame(OrderStatus::Pending, $order->status);
        $this->assertSame('userSign', $order->hintCode);
        $this->assertNull($order->completionData);
        Http::assertSent(fn (Request $request): bool => $request->data() === ['orderRef' => 'order-1']);
    }

    public function test_collect_returns_everything_about_a_complete_order(): void
    {
        $answer = $this->completedOrder(['stepUp' => ['mrtd' => true, 'face' => false], 'risk' => 'moderate']);
        Http::fake([self::BANKID.'/collect' => Http::response($answer)]);

        $order = $this->client()->collect('order-1');

        $this->assertSame(OrderStatus::Complete, $order->status);
        $this->assertSame('191212121212', $order->completionData?->user->personalNumber);
        $this->assertSame('Tolvan', $order->completionData->user->givenName);
        $this->assertSame('192.0.2.10', $order->completionData->deviceIpAddress);
        $this->assertTrue($order->completionData->mrtdChecked);
        $this->assertFalse($order->completionData->faceChecked);
        $this->assertSame(Risk::Moderate, $order->completionData->risk);
        $this->assertEquals($answer, $order->toArray());
    }

    public function test_cancel_ends_the_order(): void
    {
        Http::fake([self::BANKID.'/cancel' => Http::response('{}')]);

        $this->client()->cancel('order-1');

        Http::assertSent(fn (Request $request): bool => $request->data() === ['orderRef' => 'order-1']);
    }

    public function test_a_rejected_request_carries_bankids_error_code_but_not_its_details_in_the_message(): void
    {
        Http::fake([self::BANKID.'/auth' => Http::response(['errorCode' => 'alreadyInProgress', 'details' => 'Order already in progress for 191212121212'], 400)]);

        try {
            $this->client()->auth(new AuthRequest('192.0.2.10'));
            $this->fail('Expected a BankIdRequestException.');
        } catch (BankIdRequestException $exception) {
            $this->assertSame('alreadyInProgress', $exception->errorCode);
            $this->assertSame('Order already in progress for 191212121212', $exception->details);
            $this->assertSame(400, $exception->httpStatus);
            $this->assertStringNotContainsString('191212121212', $exception->getMessage());
        }
    }

    #[TestWith([503, 'maintenance', true])]
    #[TestWith([502, null, true])]
    #[TestWith([500, 'internalError', false])]
    #[TestWith([408, 'requestTimeout', false])]
    public function test_bankids_own_failures_are_reported_as_unavailable(int $status, ?string $errorCode, bool $isTemporary): void
    {
        Http::fake([self::BANKID.'/collect' => Http::response(['errorCode' => $errorCode, 'details' => ''], $status)]);

        try {
            $this->client()->collect('order-1');
            $this->fail('Expected a BankIdUnavailableException.');
        } catch (BankIdUnavailableException $exception) {
            $this->assertSame($errorCode, $exception->errorCode);
            $this->assertSame($isTemporary, $exception->isTemporary());
        }
    }

    public function test_an_unreachable_bankid_is_temporarily_unavailable(): void
    {
        Http::fake([self::BANKID.'/cancel' => Http::failedConnection()]);

        try {
            $this->client()->cancel('order-1');
            $this->fail('Expected a BankIdUnavailableException.');
        } catch (BankIdUnavailableException $exception) {
            $this->assertTrue($exception->isTemporary());
        }
    }

    #[DataProvider('invalidAnswers')]
    public function test_an_answer_that_makes_no_sense_is_reported_without_its_content(mixed $answer): void
    {
        Http::fake([self::BANKID.'/collect' => Http::response($answer)]);

        try {
            $this->client()->collect('order-1');
            $this->fail('Expected a BankIdUnavailableException.');
        } catch (BankIdException $exception) {
            $this->assertSame('BankID collect returned an invalid response.', $exception->getMessage());
            $this->assertNull($exception->getPrevious());
        }
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidAnswers(): array
    {
        return [
            'not json' => ['<html>proxy error</html>'],
            'nothing' => [[]],
            'unknown status' => [['orderRef' => 'order-1', 'status' => 'exploded']],
            'complete without a result' => [['orderRef' => 'order-1', 'status' => 'complete']],
            'complete without a personal number' => [['orderRef' => 'order-1', 'status' => 'complete', 'completionData' => ['user' => ['name' => 'Tolvan']]]],
        ];
    }

    public function test_it_authenticates_with_the_configured_certificate(): void
    {
        $options = $this->optionsUsedBy($this->client());

        $this->assertSame(config('bankid.environments.test.cert_path'), $options['cert']);
        $this->assertSame(config('bankid.environments.test.cert_key_path'), $options['ssl_key']);
        $this->assertSame(config('bankid.environments.test.ca_cert_path'), $options['verify']);
    }

    public function test_it_can_authenticate_with_another_relying_partys_certificate(): void
    {
        $options = $this->optionsUsedBy(BankIdClient::fromConfig('test', '/tenants/acme/cert.pem', '/tenants/acme/key.pem'));

        $this->assertSame('/tenants/acme/cert.pem', $options['cert']);
        $this->assertSame('/tenants/acme/key.pem', $options['ssl_key']);
        $this->assertSame(config('bankid.environments.test.ca_cert_path'), $options['verify']);
    }

    public function test_changing_the_certificate_gives_a_new_client(): void
    {
        $client = $this->client();

        $options = $this->optionsUsedBy($client->withCertificate(__FILE__, __FILE__));

        $this->assertSame(__FILE__, $options['cert']);
        $this->assertSame(config('bankid.environments.test.cert_path'), $this->optionsUsedBy($client)['cert']);
    }

    public function test_a_certificate_that_does_not_exist_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('BankID certificate not found: /nonexistent/cert.pem');

        $this->client()->withCertificate('/nonexistent/cert.pem', '/nonexistent/key.pem');
    }

    public function test_an_unknown_environment_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        BankIdClient::fromConfig('staging');
    }

    /**
     * @return array<string, mixed>
     */
    private function optionsUsedBy(BankIdClient $client): array
    {
        $used = [];
        Http::swap(new Factory);
        Http::fake(function (Request $request, array $options) use (&$used) {
            $used = $options;

            return Http::response($this->startedOrder());
        });

        $client->auth(new AuthRequest('192.0.2.10'));

        return $used;
    }
}
