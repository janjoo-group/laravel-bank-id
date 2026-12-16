<?php

namespace Jgroup\BankID\Tests\Concerns;

/**
 * BankID's own answers, as in the examples of its API reference.
 */
trait FakesBankIdApi
{
    /**
     * @return array<string, string>
     */
    protected function startedOrder(): array
    {
        return ['orderRef' => 'order-1', 'autoStartToken' => 'auto-1', 'qrStartToken' => 'qr-token', 'qrStartSecret' => 'qr-secret'];
    }

    /**
     * @return array<string, string>
     */
    protected function pendingOrder(string $hintCode = 'outstandingTransaction'): array
    {
        return ['orderRef' => 'order-1', 'status' => 'pending', 'hintCode' => $hintCode];
    }

    /**
     * @param  array<string, mixed>  $completionData
     * @return array<string, mixed>
     */
    protected function completedOrder(array $completionData = []): array
    {
        return [
            'orderRef' => 'order-1',
            'status' => 'complete',
            'completionData' => [
                'user' => ['personalNumber' => '191212121212', 'name' => 'Tolvan Tolvansson', 'givenName' => 'Tolvan', 'surname' => 'Tolvansson'],
                'device' => ['ipAddress' => '192.0.2.10', 'uhi' => 'OZvYM9VvyiAmG7NA5jU5zqGcVpo='],
                'bankIdIssueDate' => '2023-04-01Z',
                'signature' => $this->signature(),
                'ocspResponse' => 'b2NzcA==',
                ...$completionData,
            ],
        ];
    }

    /**
     * A signature from BankID's test environment, by its test person, of "signeringstext".
     */
    protected function signature(string $file = 'signature.xml'): string
    {
        return base64_encode((string) file_get_contents(__DIR__.'/../Fixtures/'.$file));
    }
}
