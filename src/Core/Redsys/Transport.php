<?php

namespace facilo\cobroredsys\Core\Redsys;

/** Sends one JSON POST. The Craft side uses Guzzle; tests use a fake. */
interface Transport
{
    /**
     * @return array{status:int, body:string}
     * @throws TransportTimeout when the bank doesn't answer in time
     */
    public function postJson(string $url, array $payload, int $timeoutSeconds): array;
}
