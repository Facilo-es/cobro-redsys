<?php

namespace facilo\cobroredsys\Core\Kit;

/**
 * One row of the operations table: a payment, hold, capture, refund or release sent to the provider.
 * Never holds card numbers, expiry, CVV or the customer's phone.
 */
final class Operation
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_SUCCESS = 'success';
    public const STATUS_FAILED = 'failed';

    public ?int $id = null;
    public ?int $transactionId = null;
    public ?int $orderId = null;
    public int $gatewayId = 0;
    public ?int $siteId = null;
    public string $providerOrder = '';
    public int $type = 0;
    public int $amount = 0;
    public string $currency = 'EUR';
    public string $method = 'card';
    public string $status = self::STATUS_PENDING;
    public ?string $response = null;
    public ?string $authCode = null;
    public ?string $cardBrand = null;
    public ?string $cardCountry = null;
    public ?string $signatureVersion = null;
    public bool $test = false;
    public ?\DateTimeImmutable $heldUntil = null;
    public ?\DateTimeImmutable $dateCreated = null;

    public function isSettled(): bool
    {
        return $this->status !== self::STATUS_PENDING;
    }
}
