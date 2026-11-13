<?php

namespace facilo\cobroredsys\Core\Redsys;

/**
 * Redsys order numbers: 12 digits, new for every attempt (Redsys refuses a repeat with SIS0051).
 * Two-digit year, then ten random digits. All-numeric, so every bank's setting accepts it.
 */
final class OrderNumber
{
    /**
     * @param callable(string):bool $isTaken tells whether a number is already in our table
     */
    public static function generate(callable $isTaken, ?\DateTimeInterface $now = null, int $attempts = 20): string
    {
        $year = ($now ?? new \DateTimeImmutable())->format('y');
        for ($i = 0; $i < $attempts; $i++) {
            $number = $year . str_pad((string)random_int(0, 9_999_999_999), 10, '0', STR_PAD_LEFT);
            if (!$isTaken($number)) {
                return $number;
            }
        }
        throw new \RuntimeException('Could not find a free Redsys order number.');
    }

    public static function isValid(string $number): bool
    {
        return (bool)preg_match('/^\d{4}[0-9A-Za-z]{0,8}$/', $number);
    }
}
