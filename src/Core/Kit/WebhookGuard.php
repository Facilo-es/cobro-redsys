<?php

namespace facilo\cobroredsys\Core\Kit;

/**
 * Verify, match, apply once. Every inbound provider message (notification or signed return) goes through here.
 */
final class WebhookGuard
{
    public const BAD_SIGNATURE = 'bad_signature';
    public const UNKNOWN_ORDER = 'unknown_order';
    public const MISMATCH = 'mismatch';
    public const ALREADY_SETTLED = 'already_settled';
    public const BUSY = 'busy';
    public const APPLIED = 'applied';

    public function __construct(
        private readonly OperationStore $store,
        private readonly Lock $lock,
        private readonly string $expectedMerchant,
        private readonly string $expectedTerminal,
    ) {
    }

    /**
     * @param callable(Operation, InboundMessage):void $apply runs once, inside the lock, for a pending operation
     */
    public function handle(int $gatewayId, ?int $siteId, InboundMessage $message, callable $apply): string
    {
        if (!$message->signatureValid) {
            $this->store->recordRejected($gatewayId, $siteId, $message->providerOrder, self::BAD_SIGNATURE);

            return self::BAD_SIGNATURE;
        }
        $lockName = 'cobro-op-' . $gatewayId . '-' . $message->providerOrder;
        if (!$this->lock->acquire($lockName)) {
            return self::BUSY;
        }
        try {
            $operation = $this->store->findByOrder($gatewayId, $message->providerOrder);
            if ($operation === null) {
                $this->store->recordRejected($gatewayId, $siteId, $message->providerOrder, self::UNKNOWN_ORDER);

                return self::UNKNOWN_ORDER;
            }
            if (!$this->matches($operation, $message)) {
                $this->store->recordRejected($gatewayId, $operation->siteId, $message->providerOrder, self::MISMATCH);

                return self::MISMATCH;
            }
            if ($operation->isSettled()) {
                return self::ALREADY_SETTLED;
            }
            $apply($operation, $message);
            $this->store->save($operation);

            return self::APPLIED;
        } finally {
            $this->lock->release($lockName);
        }
    }

    private function matches(Operation $operation, InboundMessage $message): bool
    {
        if ($message->amount === null || $message->amount !== $operation->amount) {
            return false;
        }
        if ($message->currency === null || strcasecmp($message->currency, $operation->currency) !== 0) {
            return false;
        }
        if ($message->merchantCode !== null && ltrim($message->merchantCode, '0') !== ltrim($this->expectedMerchant, '0')) {
            return false;
        }
        if ($message->terminal !== null && (int)$message->terminal !== (int)$this->expectedTerminal) {
            return false;
        }

        return true;
    }
}
