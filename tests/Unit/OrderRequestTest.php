<?php

namespace Jgroup\BankID\Tests\Unit;

use InvalidArgumentException;
use Jgroup\BankID\Data\AuthRequest;
use Jgroup\BankID\Data\SignRequest;
use Jgroup\BankID\Enums\UserVisibleDataFormat;
use PHPUnit\Framework\TestCase;

class OrderRequestTest extends TestCase
{
    public function test_only_what_is_given_is_sent(): void
    {
        $this->assertSame(['endUserIp' => '192.0.2.10'], (new AuthRequest('192.0.2.10'))->toArray());
    }

    public function test_every_option_is_sent_under_bankids_name_with_the_texts_encoded(): void
    {
        $request = new SignRequest(
            '192.0.2.10',
            'Jag godkänner avtalet',
            UserVisibleDataFormat::SimpleMarkdownV1,
            'sha256:abc',
            ['personalNumber' => '191212121212', 'stepUp' => ['mrtd', 'face']],
            'https://example.com/sign#nonce=1',
            returnRisk: true,
            web: ['referringDomain' => 'example.com'],
        );

        $this->assertSame([
            'endUserIp' => '192.0.2.10',
            'userVisibleData' => base64_encode('Jag godkänner avtalet'),
            'userVisibleDataFormat' => 'simpleMarkdownV1',
            'userNonVisibleData' => base64_encode('sha256:abc'),
            'requirement' => ['personalNumber' => '191212121212', 'stepUp' => ['mrtd', 'face']],
            'returnUrl' => 'https://example.com/sign#nonce=1',
            'returnRisk' => true,
            'web' => ['referringDomain' => 'example.com'],
        ], $request->toArray());
    }

    public function test_an_order_is_started_from_a_web_page_or_an_app(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new AuthRequest('192.0.2.10', web: ['referringDomain' => 'example.com'], app: ['appIdentifier' => 'com.example']);
    }
}
