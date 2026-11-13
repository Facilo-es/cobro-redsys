<?php

namespace facilo\cobroredsys\Core\Redsys;

final class Endpoints
{
    public const TEST = 'test';
    public const LIVE = 'live';

    /** Redsys's public test terminal. Safe to ship: Redsys publishes it for everyone. */
    public const TEST_MERCHANT_CODE = '999008881';
    public const TEST_TERMINAL = '1';
    public const TEST_SECRET_KEY = 'sq7HjrUOBfKmC576ILgskD5srU870gJ7';

    public static function redirect(string $environment): string
    {
        return $environment === self::LIVE
            ? 'https://sis.redsys.es/sis/realizarPago'
            : 'https://sis-t.redsys.es:25443/sis/realizarPago';
    }

    public static function rest(string $environment): string
    {
        return $environment === self::LIVE
            ? 'https://sis.redsys.es/sis/rest/trataPeticionREST'
            : 'https://sis-t.redsys.es:25443/sis/rest/trataPeticionREST';
    }

    public static function isPublicTestData(string $merchantCode, string $secretKey): bool
    {
        return trim($merchantCode) === self::TEST_MERCHANT_CODE || trim($secretKey) === self::TEST_SECRET_KEY;
    }
}
