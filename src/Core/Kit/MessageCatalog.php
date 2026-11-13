<?php

namespace facilo\cobroredsys\Core\Kit;

/**
 * Turns a provider's code into a shop line and a customer line. Strings are message keys (English source).
 */
interface MessageCatalog
{
    /** @return array{0:string,1:array<string,string>} message key and its parameters */
    public function shopMessage(string $code): array;

    public function customerMessage(string $code, bool $bizumAvailable = true): string;
}
