<?php

namespace facilo\cobroredsys\Core\Kit;

/**
 * A gateway left in test mode on a live site would mark orders paid with test cards.
 * In production it is shown only to people allowed to test.
 */
final class TestModeLock
{
    public static function hiddenAtCheckout(bool $testMode, bool $lockOn, bool $production, bool $userMayTest): bool
    {
        return $testMode && $lockOn && $production && !$userMayTest;
    }

    public static function showBanner(bool $testMode, bool $production): bool
    {
        return $testMode && $production;
    }
}
