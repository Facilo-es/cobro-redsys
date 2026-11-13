<?php

namespace facilo\cobroredsys\Craft\controllers;

use Craft;
use craft\commerce\models\Transaction;
use craft\commerce\Plugin as Commerce;
use craft\helpers\UrlHelper;
use craft\web\Controller;
use craft\web\View;
use facilo\cobroredsys\Core\Kit\Operation;
use facilo\cobroredsys\Core\Redsys\Codes;
use facilo\cobroredsys\Craft\gateways\RedsysGateway;
use facilo\cobroredsys\Plugin;
use yii\web\NotFoundHttpException;
use yii\web\Response;

/** Where the customer lands back from Redsys. The notice settles the payment; a signed return can too. */
class ReturnController extends Controller
{
    /** How long the waiting page keeps asking before it says the payment is still being confirmed. */
    public const WAIT_SECONDS = 60;

    protected array|int|bool $allowAnonymous = true;
    public $enableCsrfValidation = false;

    public function actionBack(string $hash): Response
    {
        [$transaction, $gateway] = $this->load($hash);
        $operation = $this->settleSignedReturn($gateway, $transaction);

        if ($operation?->status === Operation::STATUS_SUCCESS) {
            return $this->redirect($this->successUrl($transaction));
        }
        if ($operation?->status === Operation::STATUS_FAILED) {
            return $this->failed($transaction, $operation, $gateway);
        }

        return $this->renderTemplate('cobro-redsys/_site/wait', [
            'statusUrl' => UrlHelper::siteUrl('cobro-redsys/estado/' . $hash),
            'seconds' => self::WAIT_SECONDS,
            'orderReference' => $transaction->getOrder()?->reference,
        ], View::TEMPLATE_MODE_CP);
    }

    public function actionNotPaid(string $hash): Response
    {
        [$transaction, $gateway] = $this->load($hash);
        $operation = $this->settleSignedReturn($gateway, $transaction);
        if ($operation?->status === Operation::STATUS_SUCCESS) {
            return $this->redirect($this->successUrl($transaction));
        }

        return $this->failed($transaction, $operation, $gateway);
    }

    public function actionStatus(string $hash): Response
    {
        [$transaction, $gateway] = $this->load($hash);
        $operation = Plugin::getInstance()->operations->findPayment((string)$transaction->reference);
        $status = $operation?->status ?? Operation::STATUS_PENDING;
        $data = ['status' => $status];
        if ($status === Operation::STATUS_SUCCESS) {
            $data['redirect'] = $this->successUrl($transaction);
        } elseif ($status === Operation::STATUS_FAILED) {
            $data['redirect'] = UrlHelper::siteUrl('cobro-redsys/no-pagado/' . $hash);
        }

        return $this->asJson($data);
    }

    /** @return array{0:Transaction,1:RedsysGateway} */
    private function load(string $hash): array
    {
        $transaction = Commerce::getInstance()->getTransactions()->getTransactionByHash($hash);
        $gateway = $transaction?->getGateway();
        if ($transaction === null || !$gateway instanceof RedsysGateway || !$transaction->reference) {
            throw new NotFoundHttpException();
        }

        return [$transaction, $gateway];
    }

    /** Redsys can add the signed result to the return URL. It goes through the same guard as the notice. */
    private function settleSignedReturn(RedsysGateway $gateway, Transaction $transaction): ?Operation
    {
        $request = Craft::$app->getRequest();
        $encoded = (string)$request->getParam('Ds_MerchantParameters', '');
        $signature = (string)$request->getParam('Ds_Signature', '');
        if ($encoded !== '' && $signature !== '' && strlen($encoded) <= 16384) {
            Plugin::getInstance()->settler->settle($gateway, (string)$request->getParam('Ds_SignatureVersion', ''), $encoded, $signature);
        }

        return Plugin::getInstance()->operations->findPayment((string)$transaction->reference);
    }

    private function successUrl(Transaction $transaction): string
    {
        $order = $transaction->getOrder();
        $url = $order?->returnUrl ?: '';

        return $url !== '' ? $url : UrlHelper::siteUrl();
    }

    private function failed(Transaction $transaction, ?Operation $operation, RedsysGateway $gateway): Response
    {
        $order = $transaction->getOrder();
        $code = (string)($operation?->response ?? '9915');
        $bizum = $gateway->method() !== RedsysGateway::METHOD_CARD;
        if (!$bizum && $order !== null) {
            foreach (Commerce::getInstance()->getGateways()->getAllCustomerEnabledGateways() as $other) {
                if ($other instanceof RedsysGateway && $other->method() !== RedsysGateway::METHOD_CARD) {
                    $bizum = true;
                }
            }
        }
        $message = Craft::t('cobro-redsys', (new Codes())->customerMessage($code, $bizum));
        Craft::$app->getSession()->setError($message);

        $url = $order?->cancelUrl ?: '';

        return $this->redirect($url !== '' ? $url : UrlHelper::siteUrl());
    }
}
