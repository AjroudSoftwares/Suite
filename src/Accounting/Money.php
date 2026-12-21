<?php

declare(strict_types=1);

namespace App\Accounting;

use Symfony\Component\Intl\Currencies;

/** Amounts rounded to what their currency has: 3 decimals for dinars (millimes), 2 for euros, none for yen. */
final class Money
{
    public static function round(float $amount, ?string $currency): float
    {
        $currency = strtoupper((string) $currency);

        return round($amount, Currencies::exists($currency) ? Currencies::getFractionDigits($currency) : 2);
    }
}
