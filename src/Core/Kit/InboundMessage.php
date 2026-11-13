<?php

namespace facilo\cobroredsys\Core\Kit;

/** A provider message after its signature check, reduced to what the guard compares. */
final class InboundMessage
{
    public function __construct(
        public readonly bool $signatureValid,
        public readonly string $providerOrder,
        public readonly ?int $amount,
        public readonly ?string $currency,
        public readonly ?string $merchantCode,
        public readonly ?string $terminal,
        public readonly string $responseCode,
        public readonly array $data = [],
    ) {
    }
}
