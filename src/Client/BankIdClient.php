<?php

namespace Jgroup\BankID\Client;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Jgroup\BankID\Client\Exceptions\BankIdRequestException;
use Jgroup\BankID\Client\Exceptions\BankIdUnavailableException;
use Jgroup\BankID\RpApi\Models\AuthRequest;
use Jgroup\BankID\RpApi\Models\CancelRequest;
use Jgroup\BankID\RpApi\Models\CollectRequest;
use Jgroup\BankID\RpApi\Models\CollectResponse;
use Jgroup\BankID\RpApi\Models\SignRequest;
use Jgroup\BankID\RpApi\Models\StartTransactionResponse;
use JsonMapper;
use stdClass;

/**
 * Stateless client for the BankID RP API v6. It keeps no transaction state and throws instead
 * of returning null, so it can serve several relying-party certificates in one application:
 * create one instance per certificate.
 *
 * Uses Laravel's HTTP client, so Http::fake() works in tests.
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
        private readonly JsonMapper $mapper = new JsonMapper,
    ) {}

    /**
     * A client for one of the environments in config/bankid.php. Pass a certificate to use
     * another relying party's certificate than the configured one.
     */
    public static function fromConfig(?string $environment = null, ?string $certPath = null, ?string $certKeyPath = null): self
    {
        $environment ??= (string) config('bankid.use_environment');
        $settings = config("bankid.environments.{$environment}");

        if (! is_array($settings)) {
            throw new InvalidArgumentException("Unknown BankID environment [{$environment}].");
        }

        return new self(
            $settings['url'],
            $certPath ?? $settings['cert_path'] ?? null,
            $certKeyPath ?? $settings['cert_key_path'] ?? null,
            $settings['ca_cert_path'] ?? null,
            (int) config('bankid.timeout', 10),
            (int) config('bankid.connect_timeout', 5),
        );
    }

    /**
     * A copy of this client that authenticates with another relying-party certificate.
     */
    public function withCertificate(string $certPath, string $certKeyPath): self
    {
        foreach (['SSL certificate' => $certPath, 'SSL certificate key' => $certKeyPath] as $label => $path) {
            if (! is_file($path)) {
                throw new InvalidArgumentException("{$label} not found: {$path}");
            }
        }

        return new self($this->baseUrl, $certPath, $certKeyPath, $this->caCertPath, $this->timeoutSeconds, $this->connectTimeoutSeconds, $this->mapper);
    }

    /**
     * @return array{cert: string|null, ssl_key: string|null}
     */
    public function certificatePaths(): array
    {
        return ['cert' => $this->certPath, 'ssl_key' => $this->certKeyPath];
    }

    public function auth(AuthRequest $request): StartTransactionResponse
    {
        return $this->mapper->map($this->post('auth', $request->toArray()), StartTransactionResponse::class);
    }

    public function sign(SignRequest $request): StartTransactionResponse
    {
        return $this->mapper->map($this->post('sign', $request->toArray()), StartTransactionResponse::class);
    }

    public function collect(CollectRequest|string $request): CollectResponse
    {
        $request = is_string($request) ? new CollectRequest($request) : $request;

        return $this->mapper->map($this->post('collect', $request->toArray()), CollectResponse::class);
    }

    public function cancel(CancelRequest|string $request): void
    {
        $request = is_string($request) ? new CancelRequest($request) : $request;

        $this->post('cancel', $request->toArray());
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws BankIdRequestException
     * @throws BankIdUnavailableException
     */
    private function post(string $endpoint, array $payload): stdClass
    {
        try {
            $response = $this->http()->post($endpoint, $payload);
        } catch (ConnectionException $exception) {
            throw new BankIdUnavailableException("BankID is unreachable: {$exception->getMessage()}");
        }

        if ($response->failed()) {
            $errorCode = $response->json('errorCode');
            $details = $response->json('details');
            $message = "BankID {$endpoint} failed with HTTP {$response->status()}".($errorCode ? " ({$errorCode})" : '');
            $isTemporary = $response->serverError() || in_array($errorCode, ['internalError', 'maintenance'], true);

            throw $isTemporary
                ? new BankIdUnavailableException($message, $errorCode, $details, $response->status())
                : new BankIdRequestException($message, $errorCode, $details, $response->status());
        }

        $body = $response->object();

        if (! $body instanceof stdClass) {
            throw new BankIdUnavailableException("BankID {$endpoint} returned an invalid response.", httpStatus: $response->status());
        }

        return $body;
    }

    private function http(): PendingRequest
    {
        $options = array_filter([
            'cert' => $this->certPath,
            'ssl_key' => $this->certKeyPath,
            'verify' => $this->caCertPath,
        ], fn (?string $value): bool => $value !== null);

        return Http::baseUrl(rtrim($this->baseUrl, '/').'/')
            ->asJson()
            ->acceptJson()
            ->timeout($this->timeoutSeconds)
            ->connectTimeout($this->connectTimeoutSeconds)
            ->withOptions($options);
    }
}
