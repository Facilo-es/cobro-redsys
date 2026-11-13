<?php

namespace facilo\cobroredsys\tests\Craft;

use Craft;
use craft\commerce\elements\Order;
use craft\commerce\enums\LineItemType;
use craft\commerce\models\Transaction;
use craft\commerce\Plugin as Commerce;
use craft\commerce\records\Transaction as TransactionRecord;
use facilo\cobroredsys\Core\Redsys\Parameters;
use facilo\cobroredsys\Craft\gateways\RedsysGateway;
use facilo\cobroredsys\migrations\Install;
use facilo\cobroredsys\Plugin;
use PHPUnit\Framework\TestCase;

abstract class CraftTestCase extends TestCase
{
    protected const BASE = 'http://localhost:8080/index.php';
    protected string $jar;

    protected function tearDown(): void
    {
        // Test orders belong to the admin, so an open one would become the demo login's cart.
        $ids = (new \craft\db\Query())->select('orderId')->from('{{%commerce_lineitems}}')->where(['sku' => 'craft-test'])->column();
        foreach (Order::find()->id($ids ?: [0])->isCompleted(false)->status(null)->all() as $open) {
            Craft::$app->getElements()->deleteElement($open, true);
        }
        $this->flushConfig();
        parent::tearDown();
    }

    protected function setUp(): void
    {
        // A test that saves settings through the CP leaves this process's project config behind.
        $this->freshConfig();
        $this->edition(Plugin::EDITION_PRO);
    }

    protected function edition(string $edition): void
    {
        // The stored edition is what web requests use, so compare with that, not this process's copy.
        $this->freshConfig();
        if (Craft::$app->getProjectConfig()->get('plugins.cobro-redsys.edition') !== $edition || Plugin::getInstance()->edition !== $edition) {
            Craft::$app->getPlugins()->switchEdition('cobro-redsys', $edition);
            Plugin::getInstance()->edition = $edition;
        }
        $this->flushConfig();
    }

    /**
     * This process keeps Craft's project config lock until it ends, so web requests couldn't save
     * config or see this process's changes. Write them and let the lock go before each request.
     */
    protected function flushConfig(): void
    {
        Craft::$app->getProjectConfig()->saveModifiedConfigData();
    }

    /** Reloads project config that web requests may have changed, before this process changes it. */
    protected function freshConfig(): void
    {
        $this->flushConfig();
        // Craft compares the stored config version with its cached info row, so reload that too.
        Craft::$app->getIsInstalled(true);
        Craft::$app->getProjectConfig()->reset();
    }

    protected function gateway(string $handle = 'redsys'): RedsysGateway
    {
        $gateway = Commerce::getInstance()->getGateways()->getGatewayByHandle($handle);
        $this->assertInstanceOf(RedsysGateway::class, $gateway);

        return $gateway;
    }

    protected function order(float $price = 12.5, ?RedsysGateway $gateway = null): Order
    {
        $commerce = Commerce::getInstance();
        $order = new Order();
        $order->number = $commerce->getCarts()->generateCartNumber();
        $order->orderSiteId = Craft::$app->getSites()->getPrimarySite()->id;
        // Craft Solo allows one user, so test orders belong to the admin, as the guide's test payment does.
        $order->setEmail(\craft\elements\User::find()->admin()->one()->email);
        $order->returnUrl = 'https://shop.test/gracias';
        $order->cancelUrl = 'https://shop.test/carrito';
        $order->gatewayId = ($gateway ?? $this->gateway())->id;
        $order->addLineItem($commerce->getLineItems()->create($order, [
            'sku' => 'craft-test', 'description' => 'Test', 'price' => $price,
            'hasFreeShipping' => true, 'isShippable' => false, 'isTaxable' => false,
            'taxCategoryId' => $commerce->getTaxCategories()->getDefaultTaxCategory()->id,
            'shippingCategoryId' => $commerce->getShippingCategories()->getDefaultShippingCategory($order->getStore()->id)->id,
        ], LineItemType::Custom));
        $this->assertTrue(Craft::$app->getElements()->saveElement($order), implode(' ', $order->getFirstErrors()));

        return $order;
    }

    /** Starts a payment the way Commerce does, and returns the redirect transaction with its Redsys order number. */
    protected function start(Order $order, ?RedsysGateway $gateway = null, string $type = 'purchase'): Transaction
    {
        $gateway ??= $this->gateway();
        $transactions = Commerce::getInstance()->getTransactions();
        $tx = $transactions->createTransaction($order, null, $type);
        $tx->gatewayId = $gateway->id;
        $response = $type === 'purchase' ? $gateway->purchase($tx, $gateway->getPaymentFormModel()) : $gateway->authorize($tx, $gateway->getPaymentFormModel());
        $this->assertTrue($response->isRedirect());
        $tx->status = TransactionRecord::STATUS_REDIRECT;
        $tx->reference = $response->getTransactionReference();
        $this->assertTrue($transactions->saveTransaction($tx));

        return $tx;
    }

    /** @return array{Ds_SignatureVersion:string,Ds_MerchantParameters:string,Ds_Signature:string} */
    protected function notice(Transaction $tx, string $code = '0000', array $override = [], ?RedsysGateway $gateway = null): array
    {
        $gateway ??= $this->gateway();
        $params = array_merge([
            'Ds_Date' => date('d/m/Y'), 'Ds_Hour' => date('H:i'),
            'Ds_Amount' => (string)(int)round($tx->paymentAmount * 100),
            'Ds_Currency' => '978', 'Ds_Order' => $tx->reference,
            'Ds_MerchantCode' => $gateway->fuc(), 'Ds_Terminal' => $gateway->terminalNumber(),
            'Ds_Response' => $code, 'Ds_AuthorisationCode' => $code === '0000' ? '123456' : '',
            'Ds_TransactionType' => '0', 'Ds_SecurePayment' => '1',
            'Ds_Card_Country' => '724', 'Ds_Card_Brand' => '1',
        ], $override);
        $encoded = Parameters::encode($params);

        return ['Ds_SignatureVersion' => 'HMAC_SHA512_V2', 'Ds_MerchantParameters' => $encoded, 'Ds_Signature' => $gateway->signer()->sign($encoded, (string)$tx->reference)];
    }

    protected function webhookUrl(?RedsysGateway $gateway = null): string
    {
        return self::BASE . '?p=actions/commerce/webhooks/process-webhook&gateway=' . ($gateway ?? $this->gateway())->id;
    }

    /** @return array{0:int,1:string,2:string} status, body, Location header */
    protected function http(string $url, ?array $post = null): array
    {
        $this->flushConfig();
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_TIMEOUT => 30]);
        if ($post !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post));
        }
        $raw = (string)curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $size = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);
        $headers = substr($raw, 0, $size);
        preg_match('/^Location:\s*(\S+)/mi', $headers, $m);

        return [$status, substr($raw, $size), $m[1] ?? ''];
    }

    protected function successChildren(Transaction $tx): int
    {
        return (int)(new \craft\db\Query())->from('{{%commerce_transactions}}')
            ->where(['parentId' => $tx->id, 'status' => TransactionRecord::STATUS_SUCCESS])->count();
    }

    protected function operationRow(string $reference): array
    {
        return (new \craft\db\Query())->from(Install::OPERATIONS)->where(['redsysOrder' => $reference])->orderBy(['id' => SORT_ASC])->one() ?: [];
    }

    protected function freshOrder(Order $order): Order
    {
        Craft::$app->getElements()->invalidateAllCaches();

        return Order::find()->id($order->id)->status(null)->one();
    }

    protected function rejectedCount(): int
    {
        return (int)(new \craft\db\Query())->from(Install::REJECTED)->count();
    }

    /** Signs in to the CP as the shop's admin and returns the session's CSRF token. */
    protected function login(): string
    {
        $this->jar = tempnam(sys_get_temp_dir(), 'cr');
        // The test shop's admin password comes from the build's sites.json, passed in by the runner.
        $password = (string)getenv('CP_PASS');
        if ($password === '') {
            $this->markTestSkipped('Set CP_PASS to the test shop admin password.');
        }
        $info = json_decode($this->cp('actions/users/session-info', null, ['Accept: application/json'])[1], true);
        [$status, $body] = $this->cp('actions/users/login', ['loginName' => 'lola', 'password' => $password, 'CRAFT_CSRF_TOKEN' => $info['csrfTokenValue']], ['Accept: application/json']);
        $this->assertSame(200, $status, $body);
        $info = json_decode($this->cp('actions/users/session-info', null, ['Accept: application/json'])[1], true);

        return $info['csrfTokenValue'];
    }

    /** @return array{0:int,1:string} */
    protected function cp(string $path, ?array $post = null, array $headers = []): array
    {
        return $this->browse('admin/' . $path, $post, $headers);
    }

    /** A browser-like request on the jar's session, to any route. @return array{0:int,1:string} */
    protected function browse(string $route, ?array $post = null, array $headers = []): array
    {
        $this->flushConfig();
        $ch = curl_init(self::BASE . '?p=' . $route);
        // Craft refuses a login that sends no User-Agent, with the same message as a wrong password.
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_HTTPHEADER => $headers, CURLOPT_USERAGENT => 'cobro-redsys-tests']);
        if (isset($this->jar)) {
            curl_setopt_array($ch, [CURLOPT_COOKIEJAR => $this->jar, CURLOPT_COOKIEFILE => $this->jar]);
        }
        if ($post !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post));
        }
        $body = (string)curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        if ($status === 0) {
            $body = 'No response: ' . curl_error($ch);
        }
        curl_close($ch);

        return [$status, $body];
    }
}
