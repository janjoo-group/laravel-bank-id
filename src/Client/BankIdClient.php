<?php

namespace Jgroup\BankID\Client;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Jgroup\BankID\Client\Exceptions\BankIdRequestException;
use Jgroup\BankID\Client\Exceptions\BankIdUnavailableException;
use Jgroup\BankID\Data\AuthRequest;
use Jgroup\BankID\Data\CollectedOrder;
use Jgroup\BankID\Data\SignRequest;
use Jgroup\BankID\Data\StartedOrder;
use TypeError;
use UnexpectedValueException;
use ValueError;

/**
 * Stateless client for the BankID RP API v6. It keeps no transaction, so it can serve several
 * relying-party certificates in one application: one instance per certificate.
 *
 * Uses Laravel's HTTP client, so Http::fake() works in tests.
 *
 * @see https://developers.bankid.com/api-references/auth--sign/overview
 */
class BankIdClient
{
    /**
     * @param  string|null  $certPath  relying-party certificate (PEM) for mutual TLS
     * @param  string|null  $caCertPath  BankID's CA, used to verify the server
     */
    public function __construct(
        private readonly string $baseUrl,
        private readonly ?string $certPath = null,
        private readonly ?string $certKeyPath = null,
        private readonly ?string $caCertPath = null,
        private readonly int $timeoutSeconds = 10,
        private readonly int $connectTimeoutSeconds = 5,
    ) {}

    /**
     * A client for one of the environments in config/bankid.php. Pass a certificate to use
     * another relying party's than the configured one.
     */
    public static function fromConfig(?string $environment = null, ?string $certPath = null, ?string $certKeyPath = null): self
    {
        $environment ??= config()->string('bankid.use_environment');
        $settings = config("bankid.environments.{$environment}");

        if (! is_array($settings)) {
            throw new InvalidArgumentException("Unknown BankID environment [{$environment}].");
        }

        return new self(
            $settings['url'],
            $certPath ?? $settings['cert_path'] ?? null,
            $certKeyPath ?? $settings['cert_key_path'] ?? null,
            $settings['ca_cert_path'] ?? null,
            config()->integer('bankid.timeout', 10),
            config()->integer('bankid.connect_timeout', 5),
        );
    }

    /**
     * A copy of this client that authenticates with another relying-party certificate.
     */
    public function withCertificate(string $certPath, string $certKeyPath): self
    {
        foreach (['certificate' => $certPath, 'certificate key' => $certKeyPath] as $label => $path) {
            if (! is_file($path)) {
                throw new InvalidArgumentException("BankID {$label} not found: {$path}");
            }
        }

        return new self($this->baseUrl, $certPath, $certKeyPath, $this->caCertPath, $this->timeoutSeconds, $this->connectTimeoutSeconds);
    }

    /**
     * @throws BankIdRequestException
     * @throws BankIdUnavailableException
     */
    public function auth(AuthRequest $request): StartedOrder
    {
        return $this->post('auth', $request->toArray(), StartedOrder::fromArray(...));
    }

    /**
     * @throws BankIdRequestException
     * @throws BankIdUnavailableException
     */
    public function sign(SignRequest $request): StartedOrder
    {
        return $this->post('sign', $request->toArray(), StartedOrder::fromArray(...));
    }

    /**
     * Call it every two seconds while the order is pending. BankID returns the result of a
     * finished order once; after that it no longer knows the order.
     *
     * @throws BankIdRequestException
     * @throws BankIdUnavailableException
     */
    public function collect(string $orderRef): CollectedOrder
    {
        return $this->post('collect', ['orderRef' => $orderRef], CollectedOrder::fromArray(...));
    }

    /**
     * @throws BankIdRequestException
     * @throws BankIdUnavailableException
     */
    public function cancel(string $orderRef): void
    {
        $this->post('cancel', ['orderRef' => $orderRef], fn (): null => null);
    }

    /**
     * @template TResult
     *
     * @param  array<string, mixed>  $payload
     * @param  callable(array<string, mixed>): TResult  $read
     * @return TResult
     *
     * @throws BankIdRequestException
     * @throws BankIdUnavailableException
     */
    private function post(string $endpoint, array $payload, callable $read): mixed
    {
        try {
            $response = $this->http()->post($endpoint, $payload);
        } catch (ConnectionException $exception) {
            throw new BankIdUnavailableException("BankID is unreachable: {$exception->getMessage()}", previous: $exception);
        }

        if (! $response->successful()) {
            throw $this->failure($endpoint, $response);
        }

        $body = $response->json();

        // The previous exception is left out: BankID's answer contains personal data.
        try {
            return $read(is_array($body) ? $body : throw new UnexpectedValueException);
        } catch (TypeError|ValueError|UnexpectedValueException) {
            throw new BankIdUnavailableException("BankID {$endpoint} returned an invalid response.", httpStatus: $response->status());
        }
    }

    private function failure(string $endpoint, Response $response): BankIdRequestException|BankIdUnavailableException
    {
        $body = $response->json();
        $errorCode = is_string($body['errorCode'] ?? null) ? $body['errorCode'] : null;
        $details = is_string($body['details'] ?? null) ? $body['details'] : null;
        $message = "BankID {$endpoint} failed with HTTP {$response->status()}".($errorCode !== null ? " ({$errorCode})" : '').'.';

        return $response->clientError() && $errorCode !== 'requestTimeout'
            ? new BankIdRequestException($message, $errorCode, $details, $response->status())
            : new BankIdUnavailableException($message, $errorCode, $details, $response->status());
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl($this->baseUrl)
            ->asJson()
            ->acceptJson()
            ->timeout($this->timeoutSeconds)
            ->connectTimeout($this->connectTimeoutSeconds)
            ->withOptions(array_filter([
                'cert' => $this->certPath,
                'ssl_key' => $this->certKeyPath,
                'verify' => $this->caCertPath,
            ], fn (?string $path): bool => $path !== null));
    }
}
