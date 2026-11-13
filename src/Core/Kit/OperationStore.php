<?php

namespace facilo\cobroredsys\Core\Kit;

interface OperationStore
{
    public function findByOrder(int $gatewayId, string $providerOrder): ?Operation;

    public function isOrderTaken(string $providerOrder): bool;

    public function save(Operation $operation): void;

    /** Counts a message that failed its signature or didn't match: the dashboard's "rejected notices". */
    public function recordRejected(int $gatewayId, ?int $siteId, string $providerOrder, string $reason): void;
}
