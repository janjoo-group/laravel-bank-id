<?php

namespace Jgroup\BankID\Testing;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Str;
use Jgroup\BankID\Client\BankIdClient;
use Jgroup\BankID\Client\Exceptions\BankIdRequestException;
use Jgroup\BankID\Data\AuthRequest;
use Jgroup\BankID\Data\CollectedOrder;
use Jgroup\BankID\Data\CompletionData;
use Jgroup\BankID\Data\SignRequest;
use Jgroup\BankID\Data\StartedOrder;
use Jgroup\BankID\Data\User;
use Jgroup\BankID\Enums\OrderStatus;
use PHPUnit\Framework\Assert;

/**
 * BankID without BankID, for tests and local development. Only the calls to BankID are replaced:
 * transactions, responses and signatures are handled by the real code.
 *
 * An order waits, as when the QR code is shown, until the test says how it ends. That is kept in
 * the cache, so a browser test (or a command) can decide it for an application that runs in
 * another process, when both use the same cache store.
 */
class FakeBankIdClient extends BankIdClient
{
    private const OUTCOME = 'bankid-fake.outcome';

    private const REFUSAL = 'bankid-fake.refusal';

    private const ORDER = 'bankid-fake.order.';

    private const SECONDS_KEPT = 300;

    /** @var list<AuthRequest|SignRequest> */
    private array $started = [];

    /** @var list<string> */
    private array $cancelled = [];

    public function __construct(private readonly Repository $cache)
    {
        parent::__construct('https://bankid.invalid');
    }

    /**
     * The user completes the current order, or the next one.
     *
     * @param  string  $personalNumber  twelve digits; use a synthetic one
     */
    public function completeAs(string $personalNumber, string $name): self
    {
        return $this->outcome(['personalNumber' => $personalNumber, 'name' => $name]);
    }

    /**
     * The current order fails, or the next one.
     *
     * @param  string  $hintCode  such as userCancel or expiredTransaction
     */
    public function failWith(string $hintCode): self
    {
        return $this->outcome(['failed' => $hintCode]);
    }

    /**
     * The order goes on, but further: userSign is when the user has it open in the app.
     */
    public function waitWith(string $hintCode): self
    {
        return $this->outcome(['pending' => $hintCode]);
    }

    /**
     * BankID refuses to start the next order.
     */
    public function refuseWith(string $errorCode = 'alreadyInProgress'): self
    {
        $this->cache->put(self::REFUSAL, $errorCode, self::SECONDS_KEPT);

        return $this;
    }

    public function withCertificate(string $certPath, string $certKeyPath): self
    {
        return $this;
    }

    public function auth(AuthRequest $request): StartedOrder
    {
        return $this->startOrder($request);
    }

    public function sign(SignRequest $request): StartedOrder
    {
        return $this->startOrder($request);
    }

    public function collect(string $orderRef): CollectedOrder
    {
        $order = $this->cache->get(self::ORDER.$orderRef);

        if (! is_array($order)) {
            throw new BankIdRequestException('BankID collect failed with HTTP 400 (invalidParameters).', 'invalidParameters', 'No such order', 400);
        }

        $outcome = $this->cache->get(self::OUTCOME) ?? ['pending' => 'outstandingTransaction'];

        if (isset($outcome['pending'])) {
            return new CollectedOrder($orderRef, OrderStatus::Pending, $outcome['pending']);
        }

        // As with the real BankID, the result can be collected once.
        $this->cache->forget(self::OUTCOME);
        $this->cache->forget(self::ORDER.$orderRef);

        if (isset($outcome['failed'])) {
            return new CollectedOrder($orderRef, OrderStatus::Failed, $outcome['failed']);
        }

        return new CollectedOrder($orderRef, OrderStatus::Complete, completionData: new CompletionData(
            new User($outcome['personalNumber'], $outcome['name'], Str::before($outcome['name'], ' '), Str::after($outcome['name'], ' ')),
            $order['endUserIp'],
            bankIdIssueDate: '2024-01-01Z',
            signature: base64_encode($this->signature($order)),
            ocspResponse: base64_encode('fake'),
        ));
    }

    public function cancel(string $orderRef): void
    {
        $this->cancelled[] = $orderRef;
        $this->cache->forget(self::ORDER.$orderRef);
    }

    /**
     * @param  (callable(AuthRequest|SignRequest): bool)|null  $callback
     */
    public function assertStarted(?callable $callback = null): void
    {
        Assert::assertNotEmpty(
            array_filter($this->started, $callback ?? fn (): bool => true),
            'The expected BankID order was not started.',
        );
    }

    public function assertNothingStarted(): void
    {
        Assert::assertEmpty($this->started, 'A BankID order was started unexpectedly.');
    }

    public function assertCancelled(): void
    {
        Assert::assertNotEmpty($this->cancelled, 'No BankID order was cancelled.');
    }

    /**
     * @param  array<string, string>  $outcome
     */
    private function outcome(array $outcome): self
    {
        $this->cache->put(self::OUTCOME, $outcome, self::SECONDS_KEPT);

        return $this;
    }

    private function startOrder(AuthRequest|SignRequest $request): StartedOrder
    {
        $this->started[] = $request;
        $refusal = $this->cache->pull(self::REFUSAL);

        if (is_string($refusal)) {
            throw new BankIdRequestException("BankID refused the order ({$refusal}).", $refusal, httpStatus: 400);
        }

        $order = new StartedOrder((string) Str::uuid(), (string) Str::uuid(), (string) Str::uuid(), (string) Str::uuid());

        $this->cache->put(self::ORDER.$order->orderRef, [
            'usage' => $request instanceof SignRequest ? 'Signing' : 'Identification',
            ...$request->toArray(),
        ], self::SECONDS_KEPT);

        return $order;
    }

    /**
     * As much of BankID's signature as DigitalSignature reads.
     *
     * @param  array<string, mixed>  $order
     */
    private function signature(array $order): string
    {
        $visible = isset($order['userVisibleData']) ? "<usrVisibleData>{$order['userVisibleData']}</usrVisibleData>" : '';
        $nonVisible = isset($order['userNonVisibleData']) ? "<usrNonVisibleData>{$order['userNonVisibleData']}</usrNonVisibleData>" : '';

        return <<<XML
        <Signature xmlns="http://www.w3.org/2000/09/xmldsig#">
            <Object>
                <bankIdSignedData xmlns="http://www.bankid.com/signature/v1.0.0/types">
                    {$visible}{$nonVisible}<clientInfo><funcId>{$order['usage']}</funcId></clientInfo>
                </bankIdSignedData>
            </Object>
        </Signature>
        XML;
    }
}
