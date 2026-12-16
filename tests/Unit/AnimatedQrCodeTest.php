<?php

namespace Jgroup\BankID\Tests\Unit;

use Illuminate\Support\Carbon;
use Jgroup\BankID\Client\AnimatedQrCode;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

class AnimatedQrCodeTest extends TestCase
{
    private const QR_START_TOKEN = '67df3917-fa0d-44e5-b327-edcc928297f8';

    private const QR_START_SECRET = 'd28db9a7-4cde-429e-a983-359be676944c';

    /**
     * Expected values from the example in BankID's QR code documentation.
     */
    #[TestWith([0, 'dc69358e712458a66a7525beef148ae8526b1c71610eff2c16cdffb4cdac9bf8'])]
    #[TestWith([1, '949d559bf23403952a94d103e67743126381eda00f0b3cbddbf7c96b1adcbce2'])]
    #[TestWith([2, 'a9e5ec59cb4eee4ef4117150abc58fad7a85439a6a96ccbecc3668b41795b3f3'])]
    public function test_matches_bankids_documented_example(int $seconds, string $qrAuthCode): void
    {
        $this->assertSame(
            'bankid.'.self::QR_START_TOKEN.".{$seconds}.{$qrAuthCode}",
            AnimatedQrCode::data(self::QR_START_TOKEN, self::QR_START_SECRET, $seconds),
        );
    }

    public function test_counts_whole_seconds_since_the_start_time(): void
    {
        $startedAt = Carbon::parse('2026-12-10 12:00:00');

        $this->assertSame(
            AnimatedQrCode::data(self::QR_START_TOKEN, self::QR_START_SECRET, 2),
            AnimatedQrCode::forStartTime(self::QR_START_TOKEN, self::QR_START_SECRET, $startedAt, $startedAt->copy()->addMilliseconds(2900)),
        );
    }
}
