<?php

namespace facilo\cobroredsys\tests\Craft;

use Craft;
use craft\commerce\Plugin as Commerce;
use craft\commerce\records\Transaction as TransactionRecord;
use craft\elements\User;
use facilo\cobroredsys\Core\Redsys\Endpoints;
use facilo\cobroredsys\Craft\gateways\RedsysGateway;
use facilo\cobroredsys\Plugin;

/** T27–T31, T34–T36, T42, T57: what the gateway settings allow and who sees the gateway at checkout. */
class SettingsTest extends CraftTestCase
{
    private string $env;

    protected function setUp(): void
    {
        parent::setUp();
        $this->env = Craft::$app->env;
    }

    protected function tearDown(): void
    {
        Craft::$app->env = $this->env;
        Craft::$app->getUser()->setIdentity(null);
        $this->edition(Plugin::EDITION_PRO);
        parent::tearDown();
    }

    public function testT27TestModeOnProductionIsHiddenFromGuests(): void
    {
        $order = $this->order();
        $this->assertTrue($this->gateway()->getIsTestMode());
        Craft::$app->env = 'production';
        $this->assertFalse($this->gateway()->availableForUseWithOrder($order));
        Craft::$app->env = 'dev';
        $this->assertTrue($this->gateway()->availableForUseWithOrder($order), 'Off production, test mode stays usable');
    }

    public function testT28AdminSeesItAndTheBannerShows(): void
    {
        $order = $this->order();
        Craft::$app->env = 'production';
        Craft::$app->getUser()->setIdentity(User::find()->admin()->one());
        $this->assertTrue($this->gateway()->availableForUseWithOrder($order));
        $this->assertNotEmpty(Plugin::getInstance()->testGatewaysOnProduction(), 'The test-mode banner has a gateway to name');
    }

    public function testT29LiveWithPublicTestDetailsIsRefused(): void
    {
        $gateway = clone $this->gateway();
        $gateway->environment = Endpoints::LIVE;
        $this->assertFalse($gateway->validate());
        $this->assertArrayHasKey('environment', $gateway->getErrors());

        $gateway->merchantCode = '123456789';
        $gateway->terminal = '1';
        $gateway->secretKey = Endpoints::TEST_SECRET_KEY;
        $gateway->useTestTerminal = false;
        $this->assertFalse($gateway->validate(), 'A real FUC with the public test key is refused too');
        $this->assertArrayHasKey('environment', $gateway->getErrors());
    }

    public function testT30TestTransactionsAreLabelled(): void
    {
        $tx = $this->start($this->order());
        $this->http($this->webhookUrl(), $this->notice($tx));
        $this->assertSame(1, (int)$this->operationRow($tx->reference)['test']);
        $message = (new \craft\db\Query())->select('message')->from('{{%commerce_transactions}}')
            ->where(['parentId' => $tx->id, 'status' => TransactionRecord::STATUS_SUCCESS])->scalar();
        $this->assertMatchesRegularExpression('/^(Test|Prueba)/', (string)$message);
    }

    public function testT31EndpointPerEnvironment(): void
    {
        $this->assertSame('https://sis-t.redsys.es:25443/sis/realizarPago', Endpoints::redirect(Endpoints::TEST));
        $this->assertSame('https://sis.redsys.es/sis/realizarPago', Endpoints::redirect(Endpoints::LIVE));
        $this->assertSame(Endpoints::TEST, $this->gateway()->env());
    }

    public function testT34BizumHiddenForOtherCurrencies(): void
    {
        $bizum = $this->gateway('bizum');
        $order = $this->order(4, $bizum);
        $this->assertTrue($bizum->availableForUseWithOrder($order));
        $order->paymentCurrency = 'USD';
        $this->assertFalse($bizum->availableForUseWithOrder($order));
    }

    public function testT35BizumWithHoldsIsRefused(): void
    {
        $bizum = clone $this->gateway('bizum');
        $bizum->paymentType = TransactionRecord::TYPE_AUTHORIZE;
        $this->assertFalse($bizum->validate());
        $this->assertStringContainsString('cards only', implode(' ', $bizum->getErrors('paymentType')));
        $this->assertFalse($bizum->supportsAuthorize());
    }

    public function testT36LiteRefusesBizumWithProNote(): void
    {
        $this->edition(Plugin::EDITION_LITE);
        $bizum = clone $this->gateway('bizum');
        $this->assertFalse($bizum->validate());
        $this->assertStringContainsString('Pro', implode(' ', $bizum->getErrors('payMethods')));
        $this->assertFalse($bizum->availableForUseWithOrder($this->order(4, $bizum)));
    }

    public function testT42LiteHasNoRefunds(): void
    {
        $this->edition(Plugin::EDITION_LITE);
        $this->assertFalse($this->gateway()->supportsRefund());
        $this->assertFalse($this->gateway()->supportsAuthorize());
        $this->edition(Plugin::EDITION_PRO);
        $this->assertTrue($this->gateway()->supportsRefund());
    }

    public function testT57LiteRunsOneTerminal(): void
    {
        $gateways = Commerce::getInstance()->getGateways();
        $second = $gateways->createGateway([
            'type' => RedsysGateway::class, 'name' => 'Second terminal', 'handle' => 'redsysSecond' . random_int(100, 999),
            'isFrontendEnabled' => true, 'settings' => ['environment' => 'test', 'terminal' => '1', 'useTestTerminal' => true],
        ]);
        $this->assertTrue($gateways->saveGateway($second), json_encode($second->getErrors()));
        try {
            $order = $this->order();
            $this->edition(Plugin::EDITION_LITE);
            $this->assertTrue($this->gateway()->availableForUseWithOrder($order), 'The first terminal works on Lite');
            $this->assertFalse($second->availableForUseWithOrder($order), 'A second terminal needs Pro');
            $this->edition(Plugin::EDITION_PRO);
            $this->assertTrue($second->availableForUseWithOrder($order));
        } finally {
            $gateways->archiveGatewayById($second->id);
        }
    }
}
