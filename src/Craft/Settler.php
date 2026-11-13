<?php

namespace facilo\cobroredsys\Craft;

use Craft;
use craft\commerce\models\Transaction;
use craft\commerce\Plugin as Commerce;
use craft\commerce\records\Transaction as TransactionRecord;
use facilo\cobroredsys\Core\Kit\InboundMessage;
use facilo\cobroredsys\Core\Kit\Money;
use facilo\cobroredsys\Core\Kit\Operation;
use facilo\cobroredsys\Core\Kit\WebhookGuard;
use facilo\cobroredsys\Core\Redsys\Codes;
use facilo\cobroredsys\Core\Redsys\Parameters;
use facilo\cobroredsys\Core\Redsys\RestClient;
use facilo\cobroredsys\Core\Redsys\Signer;
use facilo\cobroredsys\Craft\gateways\RedsysGateway;
use facilo\cobroredsys\Craft\responses\StatusResponse;
use facilo\cobroredsys\Craft\stores\CraftLock;
use facilo\cobroredsys\Plugin;
use yii\base\Component;

/** Turns signed Redsys answers into Commerce transactions. Every path in goes through WebhookGuard. */
class Settler extends Component
{
    /** Days Redsys keeps a card hold open. */
    public const HOLD_DAYS = 30;

    /** Ds_ProcessedPayMethod values Redsys documents for Bizum. */
    private const BIZUM_METHODS = ['68', 'z', 'Z'];

    public function settle(RedsysGateway $gateway, string $version, string $encoded, string $signature): string
    {
        $params = Parameters::decode($encoded);
        $order = (string)(Parameters::get($params, 'Ds_Order') ?? '');
        $valid = $order !== '' && in_array($version, [Signer::V2, Signer::V1], true)
            && $gateway->signer()->verify($encoded, $signature, $order, $version);
        $amount = Parameters::get($params, 'Ds_Amount');
        $currency = Parameters::get($params, 'Ds_Currency');
        $message = new InboundMessage(
            $valid,
            $order,
            $amount !== null && ctype_digit($amount) ? (int)$amount : null,
            $currency !== null ? Parameters::currencyIso($currency) : null,
            Parameters::get($params, 'Ds_MerchantCode'),
            Parameters::get($params, 'Ds_Terminal'),
            (string)(Parameters::get($params, 'Ds_Response') ?? ''),
            $params,
        );
        $guard = new WebhookGuard(Plugin::getInstance()->operations, new CraftLock(), $gateway->fuc(), $gateway->terminalNumber());
        $result = $guard->handle((int)$gateway->id, null, $message, function(Operation $op, InboundMessage $msg) use ($gateway, $version) {
            $this->apply($gateway, $op, $msg, $version);
        });
        Craft::info("Redsys notice for {$order}: {$result}", 'cobro-redsys');

        return $result;
    }

    private function apply(RedsysGateway $gateway, Operation $op, InboundMessage $msg, string $version): void
    {
        $code = $msg->responseCode;
        $ok = Codes::isSuccess($code, $op->type);
        $op->status = $ok ? Operation::STATUS_SUCCESS : Operation::STATUS_FAILED;
        $op->response = $code;
        $op->authCode = self::clean(Parameters::get($msg->data, 'Ds_AuthorisationCode'), 12);
        $op->cardBrand = self::clean(Parameters::get($msg->data, 'Ds_Card_Brand'), 4);
        $op->cardCountry = self::clean(Parameters::get($msg->data, 'Ds_Card_Country'), 4);
        $op->signatureVersion = $version;
        $processed = (string)Parameters::get($msg->data, 'Ds_ProcessedPayMethod');
        if ($gateway->method() === RedsysGateway::METHOD_BIZUM || in_array($processed, self::BIZUM_METHODS, true)) {
            $op->method = 'bizum';
        } elseif ($op->method === 'other' && $processed !== '') {
            $op->method = 'card';
        }
        if ($ok && $op->type === 1) {
            $op->heldUntil = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->modify('+' . self::HOLD_DAYS . ' days');
        }

        $commerce = Commerce::getInstance();
        $parent = $commerce->getTransactions()->getTransactionByReferenceAndStatus($op->providerOrder, TransactionRecord::STATUS_REDIRECT);
        if ($parent === null) {
            return;
        }
        $child = $commerce->getTransactions()->createTransaction(null, $parent);
        $child->status = $ok ? TransactionRecord::STATUS_SUCCESS : TransactionRecord::STATUS_FAILED;
        $child->reference = $op->providerOrder;
        $child->code = $code;
        $child->message = $ok ? $this->paidMessage($op) : $this->failedMessage($op, $code);
        $child->response = self::safeResponse($msg->data);
        $commerce->getTransactions()->saveTransaction($child);
        $op->transactionId = $child->id;
        $child->getOrder()?->updateOrderPaidInformation();
    }

    /** Captures and refunds go over Redsys's REST API with the original order number. */
    /** Set by the order screen for a partial capture; Commerce itself always captures the full hold. */
    public ?float $captureAmount = null;

    public function rest(RedsysGateway $gateway, string $type, Transaction $transaction, string $reference): StatusResponse
    {
        $plugin = Plugin::getInstance();
        $payment = $plugin->operations->findPayment($reference);
        if ($payment === null) {
            return new StatusResponse(false, false, $reference, '', Craft::t('cobro-redsys', 'This payment is not a Redsys payment from this shop.'));
        }
        $amount = $type === RestClient::TYPE_RELEASE ? $payment->amount : Money::toMinor($transaction->paymentAmount, $payment->currency);
        if ($type !== RestClient::TYPE_REFUND && $plugin->operations->isHoldClosed($reference)) {
            return new StatusResponse(false, false, $reference, '', Craft::t('cobro-redsys', 'This hold is already captured or released.'));
        }
        if ($type === RestClient::TYPE_CAPTURE && ($amount <= 0 || $amount > $payment->amount)) {
            return new StatusResponse(false, false, $reference, '', Craft::t('cobro-redsys', 'You can capture up to {amount} on this hold.', ['amount' => self::money($payment->amount, $payment->currency)]));
        }
        if ($type === RestClient::TYPE_REFUND) {
            $left = $payment->amount - $plugin->operations->refundedTotal($reference);
            if ($amount <= 0 || $amount > $left) {
                // Refused here, so Redsys never sees an amount it would reject with SIS0057.
                return new StatusResponse(false, false, $reference, '', Craft::t('cobro-redsys', 'You can refund up to {amount} on this payment.', ['amount' => self::money(max(0, $left), $payment->currency)]));
            }
        }
        $result = $gateway->restClient()->send($type, $reference, $amount, $payment->currency, $gateway->fuc(), $gateway->terminalNumber());

        $op = new Operation();
        $op->orderId = $payment->orderId;
        $op->gatewayId = (int)$gateway->id;
        $op->siteId = $payment->siteId;
        $op->providerOrder = $reference;
        $op->type = (int)$type;
        $op->amount = $amount;
        $op->currency = $payment->currency;
        $op->method = $payment->method;
        $op->test = $gateway->getIsTestMode();
        $op->status = $result->success ? Operation::STATUS_SUCCESS : ($result->timedOut ? Operation::STATUS_PENDING : Operation::STATUS_FAILED);
        $op->response = $result->code;
        $op->signatureVersion = Signer::V2;
        $plugin->operations->save($op);

        if ($result->timedOut) {
            $message = Craft::t('cobro-redsys', "Redsys didn't answer. Check your bank's portal before you repeat the refund.");
        } elseif ($result->success) {
            $vars = ['amount' => self::money($amount, $payment->currency), 'order' => $reference];
            $message = match ($type) {
                RestClient::TYPE_REFUND => Craft::t('cobro-redsys', 'Refunded {amount} · Redsys {order}', $vars),
                RestClient::TYPE_RELEASE => Craft::t('cobro-redsys', 'Hold of {amount} released · Redsys {order}', $vars),
                default => Craft::t('cobro-redsys', 'Captured {amount} · Redsys {order}', $vars),
            };
        } else {
            $message = $this->shopLine((string)$result->code);
        }

        return new StatusResponse($result->success, false, $reference, (string)$result->code, $message, self::safeResponse($result->params));
    }

    /** "Liberar retención": type 9 cancels the hold. Commerce has no void, so the receipt shows it from our row. */
    public function release(RedsysGateway $gateway, string $reference): StatusResponse
    {
        $transaction = new Transaction();
        $transaction->paymentAmount = 0;

        return $this->rest($gateway, RestClient::TYPE_RELEASE, $transaction, $reference);
    }

    public function paidMessage(Operation $op): string
    {
        $line = Craft::t('cobro-redsys', 'Paid with {method} · Authorisation {code} · Redsys order {order}', [
            'method' => $op->method === 'bizum' ? 'Bizum' : Craft::t('cobro-redsys', 'Card'),
            'code' => $op->authCode ?: '—',
            'order' => $op->providerOrder,
        ]);
        if ($op->type === 1) {
            $line = Craft::t('cobro-redsys', 'Held · Authorisation {code} · Redsys order {order}', ['code' => $op->authCode ?: '—', 'order' => $op->providerOrder]);
        }

        return $op->test ? Craft::t('cobro-redsys', 'Test: no money was taken') . ' · ' . $line : $line;
    }

    private function failedMessage(Operation $op, string $code): string
    {
        $line = $this->shopLine($code);

        return $op->test ? Craft::t('cobro-redsys', 'Test: no money was taken') . ' · ' . $line : $line;
    }

    public function shopLine(string $code): string
    {
        [$text, $vars] = (new Codes())->shopMessage($code);

        return Craft::t('cobro-redsys', $text, $vars);
    }

    public static function money(int $minor, string $currency): string
    {
        return Craft::$app->getFormatter()->asCurrency(Money::fromMinor($minor, $currency), $currency);
    }

    private static function clean(?string $value, int $max): ?string
    {
        $value = $value !== null ? trim($value) : null;

        return $value === '' || $value === null ? null : mb_substr(preg_replace('/[^\w-]/u', '', $value), 0, $max);
    }

    /** Keeps the fields a shop needs and drops anything that identifies the card or the customer. */
    private static function safeResponse(array $params): array
    {
        $keep = ['Ds_Date', 'Ds_Hour', 'Ds_Amount', 'Ds_Currency', 'Ds_Order', 'Ds_MerchantCode', 'Ds_Terminal', 'Ds_Response', 'Ds_TransactionType', 'Ds_SecurePayment', 'Ds_AuthorisationCode', 'Ds_Card_Country', 'Ds_Card_Brand', 'Ds_ProcessedPayMethod', 'Ds_ConsumerLanguage'];
        $out = [];
        foreach ($keep as $key) {
            $value = Parameters::get($params, $key);
            if ($value !== null) {
                $out[$key] = $value;
            }
        }

        return $out;
    }
}
