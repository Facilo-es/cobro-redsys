<?php

namespace facilo\cobroredsys\Craft\responses;

use craft\commerce\base\RequestResponseInterface;

/** The outcome of a call that needs no redirect: a REST refund, capture or release, or a status lookup. */
class StatusResponse implements RequestResponseInterface
{
    public function __construct(
        private readonly bool $successful,
        private readonly bool $processing,
        private readonly string $reference,
        private readonly string $code,
        private readonly string $message,
        private readonly array $data = [],
    ) {
    }

    public function isSuccessful(): bool
    {
        return $this->successful;
    }

    public function isProcessing(): bool
    {
        return $this->processing;
    }

    public function isRedirect(): bool
    {
        return false;
    }

    public function getRedirectMethod(): string
    {
        return '';
    }

    public function getRedirectData(): array
    {
        return [];
    }

    public function getRedirectUrl(): string
    {
        return '';
    }

    public function getTransactionReference(): string
    {
        return $this->reference;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function getData(): mixed
    {
        return $this->data;
    }

    public function getMessage(): string
    {
        return $this->message;
    }

    public function redirect(): void
    {
    }
}
