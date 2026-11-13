<?php

namespace facilo\cobroredsys\Core\Redsys;

final class RestResult
{
    public function __construct(
        public readonly bool $success,
        public readonly bool $timedOut,
        public readonly ?string $code,
        public readonly array $params = [],
    ) {
    }
}
