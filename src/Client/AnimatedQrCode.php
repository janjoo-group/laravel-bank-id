<?php

namespace Jgroup\BankID\Client;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Animated QR code data for the BankID app. A new value must be shown every second, and the
 * qrStartSecret must never leave the server.
 *
 * @see https://developers.bankid.com/getting-started/frontend/qr-code
 */
final class AnimatedQrCode
{
    /**
     * @param  int  $secondsSinceStart  whole seconds since the auth/sign response was received
     */
    public static function data(string $qrStartToken, string $qrStartSecret, int $secondsSinceStart): string
    {
        $qrAuthCode = hash_hmac('sha256', (string) $secondsSinceStart, $qrStartSecret);

        return "bankid.{$qrStartToken}.{$secondsSinceStart}.{$qrAuthCode}";
    }

    public static function forStartTime(
        string $qrStartToken,
        string $qrStartSecret,
        CarbonInterface $startedAt,
        ?CarbonInterface $now = null,
    ): string {
        $seconds = max(0, (int) $startedAt->diffInSeconds($now ?? Carbon::now(), true));

        return self::data($qrStartToken, $qrStartSecret, $seconds);
    }
}
