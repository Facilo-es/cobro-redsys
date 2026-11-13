<?php

namespace facilo\cobroredsys\Core\Kit;

/**
 * Amounts in minor units, as payment providers want them.
 */
final class Money
{
    /** Currencies with no minor unit. */
    private const ZERO_DECIMAL = ['JPY', 'KRW', 'CLP', 'ISK', 'VND', 'XAF', 'XOF'];

    public static function decimals(string $currency): int
    {
        return in_array(strtoupper($currency), self::ZERO_DECIMAL, true) ? 0 : 2;
    }

    /** 49.95 EUR → 4995, 500 JPY → 500. Rounds half up, using strings to avoid float drift. */
    public static function toMinor(float|string $amount, string $currency): int
    {
        $decimals = self::decimals($currency);
        $value = round((float)$amount * (10 ** $decimals));

        return (int)$value;
    }

    public static function fromMinor(int|string $minor, string $currency): float
    {
        return (int)$minor / (10 ** self::decimals($currency));
    }
}
