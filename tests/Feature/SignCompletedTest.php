<?php

namespace Jgroup\BankID\Tests\Feature;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Jgroup\BankID\Facades\BankID;
use Jgroup\BankID\Rules\SignCompleted;
use Jgroup\BankID\Tests\Concerns\FakesBankIdApi;
use Jgroup\BankID\Tests\TestCase;

class SignCompletedTest extends TestCase
{
    use FakesBankIdApi;

    private const TEXT = 'Jag godkänner avtalet';

    private function passes(mixed $transactionId, string $text = self::TEXT): bool
    {
        return Validator::make(['transactionId' => $transactionId], ['transactionId' => ['required', new SignCompleted($text)]])->passes();
    }

    public function test_it_passes_for_the_users_own_completed_signing_of_the_text(): void
    {
        BankID::fake()->completeAs('191212121212', 'Tolvan Tolvansson');
        $transactionId = BankID::sign('192.0.2.10', self::TEXT)->transaction->id;
        BankID::collect();

        $this->assertTrue($this->passes($transactionId));
        $this->assertFalse($this->passes($transactionId, 'En annan text'));
        $this->assertFalse($this->passes('another-transaction'));
        $this->assertFalse($this->passes(null));
    }

    public function test_it_fails_without_a_transaction(): void
    {
        $this->assertFalse($this->passes('any'));
    }

    public function test_it_fails_while_the_signing_is_not_complete(): void
    {
        BankID::fake();
        $transactionId = BankID::sign('192.0.2.10', self::TEXT)->transaction->id;
        $this->assertFalse($this->passes($transactionId));

        BankID::collect();
        $this->assertFalse($this->passes($transactionId));
    }

    public function test_identifying_with_the_text_shown_is_not_signing_it(): void
    {
        BankID::fake()->completeAs('191212121212', 'Tolvan Tolvansson');
        $transactionId = BankID::auth('192.0.2.10', self::TEXT)->transaction->id;
        BankID::collect();

        $this->assertFalse($this->passes($transactionId));
    }

    public function test_it_fails_for_a_signature_that_cannot_be_read(): void
    {
        Http::fake([
            self::BANKID.'/sign' => Http::response($this->startedOrder()),
            self::BANKID.'/collect' => Http::response($this->completedOrder(['signature' => base64_encode('not xml')])),
        ]);
        $transactionId = BankID::sign('192.0.2.10', self::TEXT)->transaction->id;

        $this->assertTrue(BankID::collect()->isComplete());
        $this->assertFalse($this->passes($transactionId));
    }

    public function test_the_message_is_translated(): void
    {
        $this->app?->setLocale('sv');

        $validator = Validator::make(['transactionId' => 'any'], ['transactionId' => [new SignCompleted(self::TEXT)]]);

        $this->assertSame('Underskriften med BankID är inte giltig.', $validator->errors()->first());
    }
}
