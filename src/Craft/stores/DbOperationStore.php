<?php

namespace facilo\cobroredsys\Craft\stores;

use craft\db\Query;
use craft\helpers\Db;
use facilo\cobroredsys\Core\Kit\Operation;
use facilo\cobroredsys\Core\Kit\OperationStore;
use facilo\cobroredsys\migrations\Install;

/** The operations table in 6.8. Payment rows (type 0 and 1) are the ones the guard settles; captures, refunds and releases are rows of their own. */
class DbOperationStore implements OperationStore
{
    public const PAYMENT_TYPES = [0, 1];

    public function findByOrder(int $gatewayId, string $providerOrder): ?Operation
    {
        $row = (new Query())->from(Install::OPERATIONS)
            ->where(['gatewayId' => $gatewayId, 'redsysOrder' => $providerOrder, 'type' => self::PAYMENT_TYPES])
            ->orderBy(['id' => SORT_DESC])->one();

        return $row ? self::toOperation($row) : null;
    }

    public function findPayment(string $providerOrder): ?Operation
    {
        $row = (new Query())->from(Install::OPERATIONS)
            ->where(['redsysOrder' => $providerOrder, 'type' => self::PAYMENT_TYPES])
            ->orderBy(['id' => SORT_DESC])->one();

        return $row ? self::toOperation($row) : null;
    }

    /** Minor units already refunded (type 3, success) against one Redsys order. */
    public function refundedTotal(string $providerOrder): int
    {
        return (int)(new Query())->from(Install::OPERATIONS)
            ->where(['redsysOrder' => $providerOrder, 'type' => 3, 'status' => Operation::STATUS_SUCCESS])
            ->sum('amount');
    }

    /** A hold is closed once Redsys accepted a capture (2) or a release (9) on it. */
    public function isHoldClosed(string $providerOrder): bool
    {
        return (new Query())->from(Install::OPERATIONS)
            ->where(['redsysOrder' => $providerOrder, 'type' => [2, 9], 'status' => Operation::STATUS_SUCCESS])
            ->exists();
    }

    /** @return Operation[] every row for one Commerce order, oldest first */
    public function forOrder(int $orderId): array
    {
        $rows = (new Query())->from(Install::OPERATIONS)->where(['orderId' => $orderId])->orderBy(['id' => SORT_ASC])->all();

        return array_map([self::class, 'toOperation'], $rows);
    }

    public function isOrderTaken(string $providerOrder): bool
    {
        return (new Query())->from(Install::OPERATIONS)->where(['redsysOrder' => $providerOrder])->exists();
    }

    public function save(Operation $operation): void
    {
        $columns = [
            'transactionId' => $operation->transactionId,
            'orderId' => $operation->orderId ?? null,
            'gatewayId' => $operation->gatewayId,
            'siteId' => $operation->siteId,
            'redsysOrder' => $operation->providerOrder,
            'type' => $operation->type,
            'amount' => $operation->amount,
            'currency' => $operation->currency,
            'method' => $operation->method,
            'status' => $operation->status,
            'dsResponse' => $operation->response,
            'authCode' => $operation->authCode,
            'cardBrand' => $operation->cardBrand,
            'cardCountry' => $operation->cardCountry,
            'signatureVersion' => $operation->signatureVersion,
            'test' => $operation->test,
            'heldUntil' => $operation->heldUntil ? Db::prepareDateForDb($operation->heldUntil) : null,
        ];
        if ($operation->id) {
            Db::update(Install::OPERATIONS, $columns, ['id' => $operation->id]);
        } else {
            Db::insert(Install::OPERATIONS, $columns);
            $operation->id = (int)\Craft::$app->getDb()->getLastInsertID();
        }
    }

    public function recordRejected(int $gatewayId, ?int $siteId, string $providerOrder, string $reason): void
    {
        Db::insert(Install::REJECTED, [
            'gatewayId' => $gatewayId ?: null,
            'siteId' => $siteId,
            'redsysOrder' => mb_substr($providerOrder, 0, 40),
            'reason' => $reason,
        ]);
    }

    public static function toOperation(array $row): Operation
    {
        $op = new Operation();
        $op->id = (int)$row['id'];
        $op->transactionId = $row['transactionId'] !== null ? (int)$row['transactionId'] : null;
        $op->orderId = $row['orderId'] !== null ? (int)$row['orderId'] : null;
        $op->gatewayId = (int)$row['gatewayId'];
        $op->siteId = $row['siteId'] !== null ? (int)$row['siteId'] : null;
        $op->providerOrder = $row['redsysOrder'];
        $op->type = (int)$row['type'];
        $op->amount = (int)$row['amount'];
        $op->currency = $row['currency'];
        $op->method = $row['method'];
        $op->status = $row['status'];
        $op->response = $row['dsResponse'];
        $op->authCode = $row['authCode'];
        $op->cardBrand = $row['cardBrand'];
        $op->cardCountry = $row['cardCountry'];
        $op->signatureVersion = $row['signatureVersion'];
        $op->test = (bool)$row['test'];
        $op->heldUntil = $row['heldUntil'] ? new \DateTimeImmutable($row['heldUntil'], new \DateTimeZone('UTC')) : null;
        $op->dateCreated = new \DateTimeImmutable($row['dateCreated'], new \DateTimeZone('UTC'));

        return $op;
    }
}
