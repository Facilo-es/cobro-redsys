<?php

namespace facilo\cobroredsys\Core\Kit;

/** A mutex per order number, so a notification and a return can't both settle one payment. */
interface Lock
{
    public function acquire(string $name, int $timeoutSeconds = 10): bool;

    public function release(string $name): void;
}
