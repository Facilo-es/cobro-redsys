<?php

namespace facilo\cobroredsys\Craft\controllers;

use Craft;
use craft\commerce\elements\Order;
use craft\commerce\enums\LineItemType;
use craft\commerce\Plugin as Commerce;
use craft\commerce\records\Transaction as TransactionRecord;
use craft\db\Query;
use craft\helpers\Db;
use craft\helpers\UrlHelper;
use craft\web\Controller;
use facilo\cobroredsys\Core\Kit\Operation;
use facilo\cobroredsys\Craft\gateways\BizumGateway;
use facilo\cobroredsys\Craft\gateways\RedsysGateway;
use facilo\cobroredsys\Craft\Reachability;
use facilo\cobroredsys\Craft\Stats;
use facilo\cobroredsys\Craft\utilities\Retention;
use facilo\cobroredsys\migrations\Install;
use facilo\cobroredsys\Plugin;
use yii\web\BadRequestHttpException;
use yii\web\ForbiddenHttpException;
use yii\web\Response;

/** The setup guide, the payments dashboard and the order screen's hold and test-payment actions. */
class CpController extends Controller
{
    /** The guide's test payments: 1 € by card or Bizum (Bizum's sandbox approves under 5 €). */
    public const TEST_AMOUNT = 1.0;

    public function beforeAction($action): bool
    {
        $this->requireCpRequest();
        $permission = $action->id === 'dashboard' ? Plugin::PERMISSION_DASHBOARD : Plugin::PERMISSION_MANAGE;
        if (in_array($action->id, ['capture', 'release'], true)) {
            $permission = 'commerce-capturePayment';
        }
        $this->requirePermission($permission);

        return parent::beforeAction($action);
    }

    public function actionGuide(): Response
    {
        $plugin = Plugin::getInstance();
        $card = $this->cardGateway();
        $bizum = $this->bizumGateway();
        $ops = fn(?RedsysGateway $g, array $where) => $g && (new Query())->from(Install::OPERATIONS)
            ->where(['gatewayId' => $g->id, 'status' => Operation::STATUS_SUCCESS] + $where)->exists();
        $check = Reachability::fromUrl(UrlHelper::siteUrl('cobro-redsys'));
        $live = $card && $card->env() === 'live' && !$card->usesTestTerminal();

        $steps = [
            'terminal' => $card && $card->fuc() !== '' && !$card->hasErrors(),
            'portal' => $check->public,
            'test' => $ops($card, ['type' => [0, 1]]),
            'bizum' => $ops($bizum, ['type' => 0]),
            'refund' => $ops($card, ['type' => 3]) || $ops($bizum, ['type' => 3]),
            'live' => $live && $ops($card, ['type' => 0, 'test' => false]),
        ];

        return $this->renderTemplate('cobro-redsys/_cp/guide', [
            'card' => $card,
            'bizum' => $bizum,
            'steps' => $steps,
            'check' => $check,
            'notifyUrl' => $card?->getWebhookUrl() ?? '',
            'bankReady' => $plugin->getSettings()->bizumBankReady,
            'pro' => $plugin->isPro(),
            'liveChecks' => [
                'key' => $card && !$card->usesTestTerminal() && $card->secretKey !== '',
                'env' => $card && $card->env() === 'live',
                'notice' => $steps['test'],
                'real' => $steps['live'] && $steps['refund'],
            ],
            'testGateways' => $plugin->testGatewaysOnProduction(),
        ]);
    }

    public function actionDashboard(): Response
    {
        $plugin = Plugin::getInstance();
        $gatewayId = (int)$this->request->getQueryParam('gateway') ?: null;
        $siteId = (int)$this->request->getQueryParam('site') ?: null;
        $currency = Commerce::getInstance()->getStores()->getPrimaryStore()->getCurrency()->getCode();
        $stats = new Stats($gatewayId, $siteId, null, $currency);

        $gateways = Commerce::getInstance()->getGateways()->getAllGateways()->filter(fn($g) => $g instanceof RedsysGateway)->values()->all();

        return $this->renderTemplate('cobro-redsys/_cp/dashboard', [
            'pro' => $plugin->isPro(),
            'stats' => $stats,
            'currency' => $currency,
            'gateways' => $gateways,
            'gatewayId' => $gatewayId,
            'siteId' => $siteId,
            'settler' => $plugin->settler,
        ]);
    }

    /** Starts a 1 € test payment from the guide and sends the browser to Redsys's test page. */
    public function actionTestPayment(): ?Response
    {
        $this->requirePostRequest();
        $method = $this->request->getBodyParam('method') === 'bizum' ? 'bizum' : 'card';
        $gateway = $method === 'bizum' ? $this->bizumGateway() : $this->cardGateway();
        if (!$gateway || !$gateway->getIsTestMode()) {
            return $this->asFailure(Craft::t('cobro-redsys', 'Test payments need a Redsys gateway in test mode.'));
        }

        $commerce = Commerce::getInstance();
        $user = Craft::$app->getUser()->getIdentity();
        $order = new Order();
        $order->number = $commerce->getCarts()->generateCartNumber();
        $order->orderSiteId = Craft::$app->getSites()->getPrimarySite()->id;
        $order->setEmail($user->email);
        $guide = UrlHelper::cpUrl('cobro-redsys');
        $order->returnUrl = $guide;
        $order->cancelUrl = $guide;
        $order->gatewayId = $gateway->id;
        $line = $commerce->getLineItems()->create($order, [
            'sku' => 'cobro-redsys-test',
            'description' => Craft::t('cobro-redsys', 'Test payment'),
            'price' => self::TEST_AMOUNT,
            'hasFreeShipping' => true,
            'isShippable' => false,
            'isTaxable' => false,
        ], LineItemType::Custom);
        $order->addLineItem($line);
        if (!Craft::$app->getElements()->saveElement($order)) {
            return $this->asFailure(implode(' ', $order->getFirstErrors()));
        }

        $redirect = null;
        $transaction = null;
        try {
            $commerce->getPayments()->processPayment($order, $gateway->getPaymentFormModel(), $redirect, $transaction);
        } catch (\Throwable $e) {
            Craft::warning('Test payment could not start: ' . $e->getMessage(), 'cobro-redsys');

            return $this->asFailure(Craft::t('cobro-redsys', 'The test payment could not start. {error}', ['error' => $e->getMessage()]));
        }

        return $redirect ? $this->redirect($redirect) : $this->redirect($guide);
    }

    /** "Mi banco ya lo ha activado" (step 4). */
    public function actionBankReady(): Response
    {
        $this->requirePostRequest();
        $plugin = Plugin::getInstance();
        Craft::$app->getPlugins()->savePluginSettings($plugin, ['bizumBankReady' => (bool)$this->request->getBodyParam('ready')]);

        return $this->redirectToPostedUrl();
    }

    /** Utilities → Cobro Redsys records: saves the retention and deletes only records older than it (T61). */
    public function actionCleanUp(): Response
    {
        $this->requirePostRequest();
        $plugin = Plugin::getInstance();
        $years = (int)$this->request->getBodyParam('keepYears', $plugin->getSettings()->keepYears);
        if ($years < 1 || $years > 30) {
            return $this->asFailure(Craft::t('cobro-redsys', 'Choose between 1 and 30 years.'));
        }
        Craft::$app->getPlugins()->savePluginSettings($plugin, ['keepYears' => $years]);
        $deleted = Db::delete(Install::OPERATIONS, ['<', 'dateCreated', Db::prepareDateForDb(Retention::cutoff($years))]);
        Craft::info("Retention clean-up: {$deleted} records older than {$years} years deleted", 'cobro-redsys');

        return $this->asSuccess(Craft::t('cobro-redsys', '{count, plural, =0{No records were old enough to clear.} one{# record cleared.} other{# records cleared.}}', ['count' => $deleted]));
    }

    /** "Añadir Bizum como forma de pago": a Bizum gateway on the same terminal and key (T53). */
    public function actionAddBizum(): ?Response
    {
        $this->requirePostRequest();
        if (!Plugin::getInstance()->isPro()) {
            throw new ForbiddenHttpException('Bizum is in Pro.');
        }
        if ($existing = $this->bizumGateway()) {
            return $this->asSuccess(Craft::t('cobro-redsys', 'Bizum is already a payment option.'), redirect: $existing->getCpEditUrl());
        }
        $card = $this->cardGateway();
        if (!$card) {
            return $this->asFailure(Craft::t('cobro-redsys', 'Set up your card terminal first.'));
        }

        $gateways = Commerce::getInstance()->getGateways();
        $bizum = $gateways->createGateway([
            'type' => BizumGateway::class,
            'name' => 'Bizum',
            'handle' => $this->freeHandle('bizum'),
            'isFrontendEnabled' => true,
            'paymentType' => TransactionRecord::TYPE_PURCHASE,
            'settings' => [
                'merchantCode' => $card->merchantCode,
                'terminal' => $card->terminal,
                'secretKey' => $card->secretKey,
                'environment' => $card->environment,
                'useTestTerminal' => $card->useTestTerminal,
                'merchantName' => $card->merchantName,
                'descriptionTemplate' => $card->descriptionTemplate,
                'lockTestMode' => $card->lockTestMode,
                'payMethods' => RedsysGateway::METHOD_BIZUM,
            ],
        ]);
        if (!$gateways->saveGateway($bizum)) {
            return $this->asFailure(implode(' ', $bizum->getFirstErrors()));
        }

        return $this->asSuccess(Craft::t('cobro-redsys', 'Bizum added as a payment option.'));
    }

    /** Step 6: "Pasar a real". The gateway's own rules refuse live mode with test details. */
    public function actionGoLive(): ?Response
    {
        $this->requirePostRequest();
        $gateways = Commerce::getInstance()->getGateways();
        $changed = 0;
        foreach (array_filter([$this->cardGateway(), $this->bizumGateway()]) as $gateway) {
            $gateway->environment = 'live';
            if (!$gateways->saveGateway($gateway)) {
                return $this->asFailure(Craft::t('cobro-redsys', '{name}: {error}', ['name' => $gateway->name, 'error' => implode(' ', $gateway->getFirstErrors())]));
            }
            $changed++;
        }

        return $changed
            ? $this->asSuccess(Craft::t('cobro-redsys', 'Live. Your customers can now pay with Redsys.'))
            : $this->asFailure(Craft::t('cobro-redsys', 'Set up your card terminal first.'));
    }

    /** Step 2's check, asked from the browser so a slow site doesn't hold up the guide. */
    public function actionCheckReachable(): Response
    {
        $this->requireAcceptsJson();
        $check = Reachability::fromUrl(UrlHelper::siteUrl('cobro-redsys'))->probe(Craft::createGuzzleClient(['timeout' => 8]));

        return $this->asJson(['ok' => $check->public, 'message' => $check->message()]);
    }

    public function actionCapture(): ?Response
    {
        [$order, $transaction] = $this->heldTransaction();
        $amount = $this->request->getBodyParam('amount');
        Plugin::getInstance()->settler->captureAmount = $amount === null || $amount === '' ? null : (float)str_replace(',', '.', (string)$amount);
        $child = Commerce::getInstance()->getPayments()->captureTransaction($transaction);

        return $child->status === TransactionRecord::STATUS_SUCCESS
            ? $this->asSuccess($child->message ?: Craft::t('cobro-redsys', 'Captured.'))
            : $this->asFailure($child->message ?: Craft::t('cobro-redsys', 'Redsys refused the capture.'));
    }

    public function actionRelease(): ?Response
    {
        [$order, $transaction] = $this->heldTransaction();
        $gateway = $transaction->getGateway();
        if (!$gateway instanceof RedsysGateway) {
            throw new BadRequestHttpException('Not a Redsys payment.');
        }
        $result = Plugin::getInstance()->settler->release($gateway, (string)$transaction->reference);

        return $result->isSuccessful()
            ? $this->asSuccess(Craft::t('cobro-redsys', 'Hold released. The customer’s money is free again.'))
            : $this->asFailure($result->getMessage());
    }

    /** @return array{0: Order, 1: \craft\commerce\models\Transaction} */
    private function heldTransaction(): array
    {
        $this->requirePostRequest();
        if (!Plugin::getInstance()->isPro()) {
            throw new ForbiddenHttpException('Holds are in Pro.');
        }
        $order = Order::find()->id((int)$this->request->getRequiredBodyParam('orderId'))->one();
        if (!$order) {
            throw new BadRequestHttpException('Unknown order.');
        }
        foreach ($order->getTransactions() as $transaction) {
            if ($transaction->type === TransactionRecord::TYPE_AUTHORIZE
                && $transaction->status === TransactionRecord::STATUS_SUCCESS
                && $transaction->canCapture()
                && $transaction->getGateway() instanceof RedsysGateway) {
                return [$order, $transaction];
            }
        }
        throw new BadRequestHttpException('This order has no open Redsys hold.');
    }

    private function cardGateway(): ?RedsysGateway
    {
        foreach (Commerce::getInstance()->getGateways()->getAllGateways() as $gateway) {
            if ($gateway instanceof RedsysGateway && !$gateway instanceof BizumGateway) {
                return $gateway;
            }
        }

        return null;
    }

    private function bizumGateway(): ?BizumGateway
    {
        foreach (Commerce::getInstance()->getGateways()->getAllGateways() as $gateway) {
            if ($gateway instanceof BizumGateway) {
                return $gateway;
            }
        }

        return null;
    }

    private function freeHandle(string $base): string
    {
        $gateways = Commerce::getInstance()->getGateways();
        $handle = $base;
        for ($i = 2; $gateways->getGatewayByHandle($handle); $i++) {
            $handle = $base . $i;
        }

        return $handle;
    }
}
