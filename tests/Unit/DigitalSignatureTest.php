<?php

namespace Jgroup\BankID\Tests\Unit;

use Jgroup\BankID\Signature\DigitalSignature;
use Jgroup\BankID\Signature\UnreadableSignatureException;
use Jgroup\BankID\Tests\Concerns\FakesBankIdApi;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

class DigitalSignatureTest extends TestCase
{
    use FakesBankIdApi;

    public function test_it_reads_what_was_signed(): void
    {
        $signature = DigitalSignature::fromBase64($this->signature());

        $this->assertSame('signeringstext', $signature->userVisibleData);
        $this->assertSame('ej synlig', $signature->userNonVisibleData);
        $this->assertSame('Identification', $signature->usage);
    }

    public function test_there_is_no_text_when_the_user_only_identified(): void
    {
        $signature = DigitalSignature::fromBase64($this->signature('signature-without-visible-data.xml'));

        $this->assertNull($signature->userVisibleData);
    }

    #[TestWith([''])]
    #[TestWith(['not base64!'])]
    #[TestWith(['bm90IHhtbA=='])]
    public function test_an_unreadable_signature_is_reported_as_such(string $signature): void
    {
        $this->expectException(UnreadableSignatureException::class);

        DigitalSignature::fromBase64($signature);
    }
}
