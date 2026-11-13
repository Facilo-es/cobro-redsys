<?php

namespace facilo\cobroredsys\Craft\responses;

use Craft;
use craft\commerce\base\RequestResponseInterface;
use craft\web\View;

/** Sends the customer to Redsys's secure page with a signed POST. */
class RedirectResponse implements RequestResponseInterface
{
    public function __construct(
        private readonly string $url,
        private readonly array $fields,
        private readonly string $reference,
    ) {
    }

    public function isSuccessful(): bool
    {
        return false;
    }

    public function isProcessing(): bool
    {
        return false;
    }

    public function isRedirect(): bool
    {
        return true;
    }

    public function getRedirectMethod(): string
    {
        return 'POST';
    }

    public function getRedirectData(): array
    {
        return $this->fields;
    }

    public function getRedirectUrl(): string
    {
        return $this->url;
    }

    public function getTransactionReference(): string
    {
        return $this->reference;
    }

    public function getCode(): string
    {
        return '';
    }

    public function getData(): mixed
    {
        return ['redsysOrder' => $this->reference];
    }

    public function getMessage(): string
    {
        return '';
    }

    /** Commerce calls this when the shop has no gatewayPostRedirectTemplate of its own. */
    public function redirect(): void
    {
        $html = Craft::$app->getView()->renderTemplate('cobro-redsys/_site/redirect', [
            'url' => $this->url,
            'fields' => $this->fields,
        ], View::TEMPLATE_MODE_CP);
        $response = Craft::$app->getResponse();
        $response->format = \yii\web\Response::FORMAT_HTML;
        $response->content = $html;
        Craft::$app->end(0, $response);
    }
}
