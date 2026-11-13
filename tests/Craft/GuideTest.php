<?php

namespace facilo\cobroredsys\tests\Craft;

use Craft;
use craft\commerce\Plugin as Commerce;
use craft\db\Query;
use facilo\cobroredsys\Craft\gateways\BizumGateway;
use facilo\cobroredsys\Craft\gateways\RedsysGateway;
use facilo\cobroredsys\Craft\Reachability;
use facilo\cobroredsys\migrations\Install;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;

/** T50–T53 and T58: the setup guide follows the shop's real state, and the retry link pays that order only. */
class GuideTest extends CraftTestCase
{
    /** Gateway ids moved aside while a test needs a terminal with no payments yet. */
    private const ASIDE = 500000;
    private array $moved = [];
    private ?BizumGateway $archived = null;

    protected function tearDown(): void
    {
        $db = Craft::$app->getDb();
        $db->createCommand()->delete(Install::OPERATIONS, ['gatewayId' => $this->moved, 'redsysOrder' => 'guide-test'])->execute();
        foreach ($this->moved as $id) {
            $db->createCommand()->update(Install::OPERATIONS, ['gatewayId' => $id], ['gatewayId' => $id + self::ASIDE])->execute();
        }
        if ($this->archived) {
            // Read the table, not this process's gateway cache, which misses the one the CP added.
            $this->freshConfig();
            $gateways = Commerce::getInstance()->getGateways();
            $added = (new Query())->select(['id'])->from('{{%commerce_gateways}}')
                ->where(['type' => BizumGateway::class])->andWhere(['not', ['id' => $this->archived->id]])->column();
            foreach ($added as $id) {
                $gateways->archiveGatewayById((int)$id);
                $db->createCommand()->delete('{{%commerce_gateways}}', ['id' => $id])->execute();
            }
            $this->archived->isArchived = false;
            $this->archived->dateArchived = null;
            $this->freshConfig();
            $gateways->saveGateway($this->archived);
        }
        if (isset($this->jar) && is_file($this->jar)) {
            unlink($this->jar);
        }
        parent::tearDown();
    }

    /** @return array<string, bool> step => ticked, in the guide's order */
    private function ticks(): array
    {
        [$status, $body] = $this->cp('cobro-redsys');
        $this->assertSame(200, $status);
        preg_match_all('/<li class="cr-step( done)?"/', $body, $m);
        $this->assertCount(6, $m[0], 'Six steps');

        return array_combine(['terminal', 'portal', 'test', 'bizum', 'refund', 'live'], array_map(fn($d) => $d !== '', $m[1]));
    }

    private function addOperation(RedsysGateway $gateway, int $type, string $method = 'card'): void
    {
        Craft::$app->getDb()->createCommand()->insert(Install::OPERATIONS, [
            'orderId' => 0, 'gatewayId' => $gateway->id, 'siteId' => 1, 'redsysOrder' => 'guide-test', 'type' => $type,
            'amount' => 100, 'currency' => 'EUR', 'method' => $method, 'status' => 'success', 'test' => true,
            'dateCreated' => gmdate('Y-m-d H:i:s'), 'dateUpdated' => gmdate('Y-m-d H:i:s'), 'uid' => \craft\helpers\StringHelper::UUID(),
        ])->execute();
    }

    public function testT50GuideTicksFollowRealState(): void
    {
        $card = $this->gateway();
        $bizum = $this->gateway('bizum');
        $db = Craft::$app->getDb();
        foreach ([$card->id, $bizum->id] as $id) {
            $db->createCommand()->update(Install::OPERATIONS, ['gatewayId' => $id + self::ASIDE], ['gatewayId' => $id])->execute();
            $this->moved[] = (int)$id;
        }
        $this->login();

        $this->assertSame(['terminal' => true, 'portal' => false, 'test' => false, 'bizum' => false, 'refund' => false, 'live' => false], $this->ticks(), 'A fresh terminal on localhost');

        $this->addOperation($card, 0);
        $this->assertSame([true, false, true, false, false, false], array_values($this->ticks()), 'Card test payment ticks step 3 only');

        $this->addOperation($bizum, 0, 'bizum');
        $this->addOperation($card, 3);
        $this->assertSame([true, false, true, true, true, false], array_values($this->ticks()), 'Bizum and refund tick 4 and 5; test payments never tick "live"');
    }

    public function testT51ReachabilityWarnsOnPrivateHostsAndPasswords(): void
    {
        foreach (['http://tienda.test/', 'https://localhost/', 'https://shop.ddev.site/', 'https://192.168.1.20/', 'https://user:pw@tienda.es/', 'http://tienda.es/'] as $url) {
            $this->assertFalse(Reachability::fromUrl($url)->public, $url);
        }
        $this->assertSame('auth', Reachability::fromUrl('https://user:pw@tienda.es/')->reason);

        $client = fn(Response ...$r) => new Client(['handler' => HandlerStack::create(new MockHandler($r))]);
        $public = Reachability::fromUrl('https://tienda.es/cobro-redsys');
        $this->assertTrue($public->probe($client(new Response(200)))->public);
        $this->assertSame('auth', $public->probe($client(new Response(401, ['WWW-Authenticate' => 'Basic'])))->reason, 'Basic-auth staging site');
        $this->assertSame('down', $public->probe($client(new Response(503)))->reason);
        $this->assertStringContainsString('tienda.test', Reachability::fromUrl('http://tienda.test/')->message());

        // The guide asks the same check from the browser for this shop, which runs on localhost.
        $this->login();
        [$status, $body] = $this->cp('actions/cobro-redsys/cp/check-reachable', null, ['Accept: application/json']);
        $this->assertSame(200, $status, $body);
        $this->assertFalse(json_decode($body, true)['ok']);
    }

    public function testT52BankEmailCarriesTerminalDetails(): void
    {
        $card = $this->gateway();
        $this->login();
        [, $body] = $this->cp('cobro-redsys');
        $this->assertSame(1, preg_match('/data-cr-copy="([^"]*' . preg_quote($card->fuc(), '/') . '[^"]*)"/', $body, $m), 'The copyable bank email names the FUC');
        $email = html_entity_decode($m[1], ENT_QUOTES);
        $this->assertStringContainsString('Bizum', $email);
        $this->assertMatchesRegularExpression('/\b' . preg_quote($card->terminalNumber(), '/') . '\b/', $email);
        $key = $card->usesTestTerminal() ? \facilo\cobroredsys\Core\Redsys\Endpoints::TEST_SECRET_KEY : (string)$card->secretKey;
        $this->assertNotSame('', $key);
        $this->assertStringNotContainsString($key, $email, 'Never the secret key');
    }

    public function testT53AddBizumMakesASecondGatewayOnTheSameTerminal(): void
    {
        $card = $this->gateway();
        $this->archived = $this->gateway('bizum');
        $this->archived->isArchived = true;
        $this->assertTrue(Commerce::getInstance()->getGateways()->saveGateway($this->archived));

        $csrf = $this->login();
        [$status, $body] = $this->cp('actions/cobro-redsys/cp/add-bizum', ['CRAFT_CSRF_TOKEN' => $csrf], ['Accept: application/json']);
        $this->assertSame(200, $status, $body);

        Craft::$app->getProjectConfig()->reset();
        $added = (new Query())->from('{{%commerce_gateways}}')->where(['type' => BizumGateway::class, 'isArchived' => false])->one();
        $this->assertNotEmpty($added, 'A Bizum gateway exists');
        $settings = json_decode($added['settings'], true);
        foreach (['merchantCode', 'terminal', 'secretKey', 'environment', 'useTestTerminal'] as $key) {
            $this->assertEquals($card->$key, $settings[$key], $key);
        }

        [$status, $body] = $this->cp('actions/cobro-redsys/cp/add-bizum', ['CRAFT_CSRF_TOKEN' => $csrf], ['Accept: application/json']);
        $this->assertSame(200, $status);
        $this->assertSame(1, (int)(new Query())->from('{{%commerce_gateways}}')->where(['type' => BizumGateway::class, 'isArchived' => false])->count(), 'A second click adds nothing');
    }

    public function testT58RetryLinkOpensPaymentForThatOrderOnly(): void
    {
        $gateway = $this->gateway();
        $order = $this->order(9.5, $gateway);
        $other = $this->order(4.0, $gateway);
        $tx = $this->start($order, $gateway);
        $this->http($this->webhookUrl($gateway), $this->notice($tx, '0190'));

        $this->login();
        [, $page] = $this->cp('commerce/orders/' . $order->id);
        $this->assertSame(1, preg_match('/data-cr-copy="([^"]+)"[^>]*data-cr-note="cr-copied-' . $order->id . '"/', $page, $m), 'Failed order shows "Copy payment link"');
        $link = html_entity_decode($m[1], ENT_QUOTES);
        $this->assertStringContainsString($order->number, $link);
        $this->assertStringNotContainsString($other->number, $link);

        // The customer opens the link: that order becomes their cart, ready to pay again.
        $route = substr($link, strpos($link, 'p=') + 2);
        $this->browse(str_replace('&amp;', '&', $route));
        [, $cart] = $this->browse('actions/commerce/cart/get-cart', null, ['Accept: application/json']);
        $this->assertSame($order->number, json_decode($cart, true)['cart']['number'] ?? null);

        $this->edition(\facilo\cobroredsys\Plugin::EDITION_LITE);
        [, $page] = $this->cp('commerce/orders/' . $order->id);
        $this->assertStringNotContainsString('cr-copied-' . $order->id, $page, 'Lite has no retry link');
    }
}
