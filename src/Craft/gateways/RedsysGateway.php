<?php

namespace facilo\cobroredsys\Craft\gateways;

use Craft;
use craft\commerce\base\Gateway;
use craft\commerce\base\RequestResponseInterface;
use craft\commerce\elements\Order;
use craft\commerce\models\payments\BasePaymentForm;
use craft\commerce\models\payments\OffsitePaymentForm;
use craft\commerce\models\PaymentSource;
use craft\commerce\models\Transaction;
use craft\commerce\records\Transaction as TransactionRecord;
use craft\helpers\App;
use craft\helpers\UrlHelper;
use craft\web\Response as WebResponse;
use craft\web\View;
use facilo\cobroredsys\Core\Kit\Money;
use facilo\cobroredsys\Core\Kit\Operation;
use facilo\cobroredsys\Core\Kit\TestModeLock;
use facilo\cobroredsys\Core\Redsys\Endpoints;
use facilo\cobroredsys\Core\Redsys\OrderNumber;
use facilo\cobroredsys\Core\Redsys\Parameters;
use facilo\cobroredsys\Core\Redsys\RestClient;
use facilo\cobroredsys\Core\Redsys\Signer;
use facilo\cobroredsys\Craft\responses\RedirectResponse;
use facilo\cobroredsys\Craft\responses\StatusResponse;
use facilo\cobroredsys\Craft\stores\GuzzleTransport;
use facilo\cobroredsys\Plugin;

/**
 * Redsys redirect gateway: card, Bizum, or both on Redsys's page.
 *
 * @property-read bool $isTestMode
 */
class RedsysGateway extends Gateway
{
    public const METHOD_CARD = 'card';
    public const METHOD_BIZUM = 'bizum';
    public const METHOD_BOTH = 'both';

    public string $merchantCode = '';
    public string $terminal = '1';
    public string $secretKey = '';
    public string $environment = Endpoints::TEST;
    public bool|string $useTestTerminal = false;
    public string $payMethods = self::METHOD_CARD;
    public string $merchantName = '';
    public string $descriptionTemplate = 'Pedido {reference}';
    public bool|string $lockTestMode = true;

    public static function displayName(): string
    {
        return Craft::t('cobro-redsys', 'Redsys (card and Bizum)');
    }

    public function init(): void
    {
        parent::init();
        $this->paymentType = $this->paymentType ?: TransactionRecord::TYPE_PURCHASE;
    }

    // Settings -----------------------------------------------------------------

    public function getSettingsHtml(): ?string
    {
        return Craft::$app->getView()->renderTemplate('cobro-redsys/_cp/gateway-settings', [
            'gateway' => $this,
            'pro' => Plugin::getInstance()->isPro(),
            'maskedKey' => $this->maskedKey(),
        ], View::TEMPLATE_MODE_CP);
    }

    public function defineRules(): array
    {
        $rules = parent::defineRules();
        $rules[] = [['terminal'], 'required'];
        $rules[] = [['merchantCode', 'secretKey'], 'required', 'when' => fn() => !$this->usesTestTerminal()];
        $rules[] = [['merchantCode'], function() {
            if (!$this->usesTestTerminal() && !preg_match('/^\d{9}$/', $this->fuc())) {
                $this->addError('merchantCode', Craft::t('cobro-redsys', 'The merchant code has 9 digits.'));
            }
        }];
        $rules[] = [['terminal'], function() {
            if (!preg_match('/^\d{1,3}$/', (string)App::parseEnv($this->terminal))) {
                $this->addError('terminal', Craft::t('cobro-redsys', 'The terminal has 1 to 3 digits.'));
            }
        }];
        $rules[] = [['secretKey'], function() {
            $key = (string)App::parseEnv($this->secretKey);
            if (!$this->usesTestTerminal() && (strlen($key) !== 32 || base64_decode($key, true) === false)) {
                $this->addError('secretKey', Craft::t('cobro-redsys', 'The key must be 32 characters long.'));
            }
        }];
        $rules[] = [['environment'], function() {
            if ($this->environment === Endpoints::LIVE && ($this->usesTestTerminal() || Endpoints::isPublicTestData($this->fuc(), (string)App::parseEnv($this->secretKey)))) {
                $this->addError('environment', Craft::t('cobro-redsys', "You can't go live with Redsys's public test details."));
            }
        }];
        $rules[] = [['payMethods'], 'in', 'range' => [self::METHOD_CARD, self::METHOD_BIZUM, self::METHOD_BOTH]];
        $rules[] = [['payMethods'], function() {
            if ($this->payMethods !== self::METHOD_CARD && !Plugin::getInstance()->isPro()) {
                $this->addError('payMethods', Craft::t('cobro-redsys', 'Lite supports one terminal. With Pro you can use several terminals and Bizum.'));
            }
        }];
        $rules[] = [['paymentType'], function() {
            if ($this->paymentType === TransactionRecord::TYPE_AUTHORIZE && (!Plugin::getInstance()->isPro() || $this->payMethods !== self::METHOD_CARD)) {
                $this->addError('paymentType', Craft::t('cobro-redsys', 'Holds are a Pro feature and work with cards only.'));
            }
        }];

        return $rules;
    }

    public function usesTestTerminal(): bool
    {
        return App::parseBooleanEnv($this->useTestTerminal) ?? false;
    }

    public function getIsTestMode(): bool
    {
        return $this->usesTestTerminal() || $this->env() === Endpoints::TEST;
    }

    public function env(): string
    {
        return $this->usesTestTerminal() ? Endpoints::TEST : (App::parseEnv($this->environment) === Endpoints::LIVE ? Endpoints::LIVE : Endpoints::TEST);
    }

    public function fuc(): string
    {
        return $this->usesTestTerminal() ? Endpoints::TEST_MERCHANT_CODE : trim((string)App::parseEnv($this->merchantCode));
    }

    public function terminalNumber(): string
    {
        return $this->usesTestTerminal() ? Endpoints::TEST_TERMINAL : trim((string)App::parseEnv($this->terminal));
    }

    public function signer(): Signer
    {
        return new Signer($this->usesTestTerminal() ? Endpoints::TEST_SECRET_KEY : trim((string)App::parseEnv($this->secretKey)));
    }

    public function maskedKey(): string
    {
        $key = trim((string)App::parseEnv($this->secretKey));

        return $key === '' ? '' : '••••••••' . substr($key, -3);
    }

    public function method(): string
    {
        return $this->payMethods;
    }

    public function restClient(): RestClient
    {
        return new RestClient(new GuzzleTransport(), $this->signer(), $this->env());
    }

    // Checkout ------------------------------------------------------------------

    public function getPaymentFormHtml(array $params): ?string
    {
        return Craft::$app->getView()->renderTemplate('cobro-redsys/_site/payment-form', [
            'gateway' => $this,
            'method' => $this->method(),
        ] + $params, View::TEMPLATE_MODE_CP);
    }

    public function getPaymentFormModel(): BasePaymentForm
    {
        return new OffsitePaymentForm();
    }

    public function availableForUseWithOrder(Order $order): bool
    {
        if (!parent::availableForUseWithOrder($order)) {
            return false;
        }
        if ($order->getTotalPrice() <= 0 || Parameters::currencyCode($order->getPaymentCurrency()) === null) {
            return false;
        }
        if ($this->method() !== self::METHOD_CARD && strtoupper($order->getPaymentCurrency()) !== 'EUR') {
            return false;
        }
        $plugin = Plugin::getInstance();
        if (!$plugin->isPro() && ($this->method() !== self::METHOD_CARD || !$plugin->isLiteGateway($this))) {
            return false;
        }
        $user = Craft::$app->getUser()->getIdentity();
        $hidden = TestModeLock::hiddenAtCheckout(
            $this->getIsTestMode(),
            App::parseBooleanEnv($this->lockTestMode) ?? true,
            Craft::$app->env === 'production',
            $user !== null && $user->can('cobroRedsys-testPayments'),
        );

        return !$hidden;
    }

    public function purchase(Transaction $transaction, BasePaymentForm $form): RequestResponseInterface
    {
        return $this->startPayment($transaction, 0);
    }

    public function authorize(Transaction $transaction, BasePaymentForm $form): RequestResponseInterface
    {
        return $this->startPayment($transaction, 1);
    }

    private function startPayment(Transaction $transaction, int $type): RequestResponseInterface
    {
        $plugin = Plugin::getInstance();
        $order = $transaction->getOrder();
        $currency = strtoupper((string)$transaction->paymentCurrency);
        $number = OrderNumber::generate(fn(string $n) => $plugin->operations->isOrderTaken($n));

        $operation = new Operation();
        $operation->orderId = $order?->id;
        $operation->gatewayId = (int)$this->id;
        $operation->siteId = $order?->orderSiteId;
        $operation->providerOrder = $number;
        $operation->type = $type;
        $operation->amount = Money::toMinor($transaction->paymentAmount, $currency);
        $operation->currency = $currency;
        $operation->method = $this->method() === self::METHOD_BIZUM ? 'bizum' : ($this->method() === self::METHOD_BOTH ? 'other' : 'card');
        $operation->test = $this->getIsTestMode();
        $plugin->operations->save($operation);

        $language = $order?->orderLanguage ?: Craft::$app->language;
        $fields = [
            'DS_MERCHANT_AMOUNT' => (string)$operation->amount,
            'DS_MERCHANT_ORDER' => $number,
            'DS_MERCHANT_MERCHANTCODE' => $this->fuc(),
            'DS_MERCHANT_CURRENCY' => Parameters::currencyCode($currency),
            'DS_MERCHANT_TRANSACTIONTYPE' => (string)$type,
            'DS_MERCHANT_TERMINAL' => $this->terminalNumber(),
            'DS_MERCHANT_MERCHANTURL' => $this->getWebhookUrl(),
            'DS_MERCHANT_URLOK' => UrlHelper::siteUrl('cobro-redsys/volver/' . $transaction->hash),
            'DS_MERCHANT_URLKO' => UrlHelper::siteUrl('cobro-redsys/no-pagado/' . $transaction->hash),
            'DS_MERCHANT_CONSUMERLANGUAGE' => Parameters::language($language),
            'DS_MERCHANT_MERCHANTNAME' => $this->merchantName !== '' ? App::parseEnv($this->merchantName) : Craft::$app->getSites()->getCurrentSite()->getName(),
            'DS_MERCHANT_PRODUCTDESCRIPTION' => Parameters::description($this->descriptionTemplate, $order?->reference, (string)$order?->number),
            'DS_MERCHANT_PAYMETHODS' => match ($this->method()) {
                self::METHOD_BIZUM => Parameters::PAYMETHOD_BIZUM,
                self::METHOD_CARD => Parameters::PAYMETHOD_CARD,
                default => null,
            },
        ];
        $encoded = Parameters::encode($fields);

        return new RedirectResponse(Endpoints::redirect($this->env()), [
            'Ds_SignatureVersion' => Signer::V2,
            'Ds_MerchantParameters' => $encoded,
            'Ds_Signature' => $this->signer()->sign($encoded, $number),
        ], $number);
    }

    public function completePurchase(Transaction $transaction): RequestResponseInterface
    {
        return $this->statusOf($transaction);
    }

    public function completeAuthorize(Transaction $transaction): RequestResponseInterface
    {
        return $this->statusOf($transaction);
    }

    /** Commerce's own complete-payment route only reports what the signed notice already settled. */
    private function statusOf(Transaction $transaction): RequestResponseInterface
    {
        $reference = (string)$transaction->getParent()?->reference ?: (string)$transaction->reference;
        $operation = Plugin::getInstance()->operations->findPayment($reference);
        if ($operation === null || !$operation->isSettled()) {
            return new StatusResponse(false, true, $reference, '', Craft::t('cobro-redsys', 'Waiting for the notice from Redsys.'));
        }

        return new StatusResponse($operation->status === Operation::STATUS_SUCCESS, false, $reference, (string)$operation->response, '');
    }

    // Notifications -------------------------------------------------------------

    public function supportsWebhooks(): bool
    {
        return true;
    }

    public function processWebHook(): WebResponse
    {
        $request = Craft::$app->getRequest();
        $response = Craft::$app->getResponse();
        $response->format = WebResponse::FORMAT_RAW;
        $response->data = '';
        if (!$request->getIsPost() || strlen($request->getRawBody()) > 16384) {
            $response->setStatusCode($request->getIsPost() ? 413 : 405);

            return $response;
        }
        if (!self::withinRateLimit((string)$request->getUserIP())) {
            $response->setStatusCode(429);
            $response->getHeaders()->set('Retry-After', '60');

            return $response;
        }
        Plugin::getInstance()->settler->settle(
            $this,
            (string)$request->getBodyParam('Ds_SignatureVersion', ''),
            (string)$request->getBodyParam('Ds_MerchantParameters', ''),
            (string)$request->getBodyParam('Ds_Signature', ''),
        );

        return $response;
    }

    /** Notices allowed per sender address per minute. Redsys sends one per payment, plus a few retries. */
    public const NOTICES_PER_MINUTE = 120;

    public static function withinRateLimit(string $ip): bool
    {
        $cache = Craft::$app->getCache();
        $key = 'cobro-redsys-notices-' . md5($ip) . '-' . intdiv(time(), 60);
        $count = (int)$cache->get($key) + 1;
        $cache->set($key, $count, 120);

        return $count <= self::NOTICES_PER_MINUTE;
    }

    public function getTransactionHashFromWebhook(): ?string
    {
        $params = Parameters::decode((string)Craft::$app->getRequest()->getBodyParam('Ds_MerchantParameters', ''));
        $order = (string)Parameters::get($params, 'Ds_Order');
        if (!OrderNumber::isValid($order)) {
            return null;
        }
        $parent = \craft\commerce\Plugin::getInstance()->getTransactions()->getTransactionByReferenceAndStatus($order, TransactionRecord::STATUS_REDIRECT);

        return $parent?->hash;
    }

    // Holds, captures and refunds -------------------------------------------------

    public function supportsAuthorize(): bool
    {
        return Plugin::getInstance()->isPro() && $this->method() === self::METHOD_CARD;
    }

    public function supportsCapture(): bool
    {
        return $this->supportsAuthorize();
    }

    public function supportsRefund(): bool
    {
        return Plugin::getInstance()->isPro();
    }

    public function supportsPartialRefund(): bool
    {
        return Plugin::getInstance()->isPro();
    }

    public function supportsPurchase(): bool
    {
        return true;
    }

    public function supportsCompletePurchase(): bool
    {
        return true;
    }

    public function supportsCompleteAuthorize(): bool
    {
        return true;
    }

    public function supportsPaymentSources(): bool
    {
        return false;
    }

    public function capture(Transaction $transaction, string $reference): RequestResponseInterface
    {
        $settler = Plugin::getInstance()->settler;
        if ($settler->captureAmount !== null) {
            $transaction->paymentAmount = $settler->captureAmount;
            $transaction->amount = $settler->captureAmount / ($transaction->paymentRate ?: 1);
        }

        return $settler->rest($this, RestClient::TYPE_CAPTURE, $transaction, $reference);
    }

    public function refund(Transaction $transaction): RequestResponseInterface
    {
        return Plugin::getInstance()->settler->rest($this, RestClient::TYPE_REFUND, $transaction, (string)$transaction->getParent()?->reference);
    }

    public function createPaymentSource(BasePaymentForm $sourceData, int $customerId): PaymentSource
    {
        throw new \craft\commerce\errors\NotImplementedException('Redsys tokens are not supported.');
    }

    public function deletePaymentSource(string $token): bool
    {
        return false;
    }
}
