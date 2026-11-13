<?php

namespace facilo\cobroredsys\Craft\gateways;

use Craft;

/** The same terminal as a separate "Bizum" option at checkout (F4, Pro). EUR only, no holds. */
class BizumGateway extends RedsysGateway
{
    public string $payMethods = self::METHOD_BIZUM;

    public static function displayName(): string
    {
        return Craft::t('cobro-redsys', 'Bizum (Redsys)');
    }

    public function method(): string
    {
        return self::METHOD_BIZUM;
    }
}
