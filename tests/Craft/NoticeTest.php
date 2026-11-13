<?php

namespace facilo\cobroredsys\tests\Craft;

use Craft;
use craft\commerce\Plugin as Commerce;
use craft\commerce\records\Transaction as TransactionRecord;
use facilo\cobroredsys\Craft\gateways\RedsysGateway;

/** T9–T19: signed notices and returns over real HTTP, against the running test shop. */
class NoticeTest extends CraftTestCase
{
    public function testT9ValidNoticePaysTheOrder(): void
    {
        $order = $this->order(12.5);
        $tx = $this->start($order);
        [$status] = $this->http($this->webhookUrl(), $this->notice($tx));
        $this->assertSame(200, $status);
        $this->assertSame(1, $this->successChildren($tx));
        $this->assertSame('success', $this->operationRow($tx->reference)['status']);
        $this->assertSame('123456', $this->operationRow($tx->reference)['authCode']);
        $this->assertTrue($this->freshOrder($order)->getIsPaid());
    }

    public function testT10DeclinedNoticeLeavesOrderUnpaid(): void
    {
        $order = $this->order(9.95);
        $tx = $this->start($order);
        $this->http($this->webhookUrl(), $this->notice($tx, '0190'));
        $row = $this->operationRow($tx->reference);
        $this->assertSame('failed', $row['status']);
        $this->assertSame('0190', $row['dsResponse']);
        $child = (new \craft\db\Query())->from('{{%commerce_transactions}}')->where(['parentId' => $tx->id])->one();
        $this->assertSame(TransactionRecord::STATUS_FAILED, $child['status']);
        $this->assertStringNotContainsString('0190', $child['message'], 'The shop sees words, not the raw code');
        $this->assertFalse($this->freshOrder($order)->getIsPaid());
    }

    public function testT11BadSignatureChangesNothing(): void
    {
        $order = $this->order();
        $tx = $this->start($order);
        $notice = $this->notice($tx);
        $notice['Ds_Signature'] = strrev($notice['Ds_Signature']);
        $before = $this->rejectedCount();
        $this->http($this->webhookUrl(), $notice);
        $this->assertSame('pending', $this->operationRow($tx->reference)['status']);
        $this->assertSame(0, $this->successChildren($tx));
        $this->assertSame($before + 1, $this->rejectedCount());
        $this->assertFalse($this->freshOrder($order)->getIsPaid());
    }

    public function testT12AmountMismatchIsRejected(): void
    {
        $order = $this->order(30);
        $tx = $this->start($order);
        $this->http($this->webhookUrl(), $this->notice($tx, '0000', ['Ds_Amount' => '100']));
        $this->assertSame('pending', $this->operationRow($tx->reference)['status']);
        $this->assertFalse($this->freshOrder($order)->getIsPaid());
    }

    public function testT13MerchantOrTerminalMismatchIsRejected(): void
    {
        foreach ([['Ds_MerchantCode' => '123456789'], ['Ds_Terminal' => '7']] as $override) {
            $order = $this->order();
            $tx = $this->start($order);
            $this->http($this->webhookUrl(), $this->notice($tx, '0000', $override));
            $this->assertSame('pending', $this->operationRow($tx->reference)['status'], json_encode($override));
            $this->assertFalse($this->freshOrder($order)->getIsPaid());
        }
    }

    public function testT14SameNoticeTwiceGivesOneSuccess(): void
    {
        $tx = $this->start($this->order());
        $notice = $this->notice($tx);
        $this->http($this->webhookUrl(), $notice);
        [$status] = $this->http($this->webhookUrl(), $notice);
        $this->assertSame(200, $status);
        $this->assertSame(1, $this->successChildren($tx));
    }

    public function testT15NoticeAndReturnAtTheSameTimeGiveOneSuccess(): void
    {
        for ($round = 0; $round < 5; $round++) {
            $tx = $this->start($this->order());
            $notice = $this->notice($tx);
            $multi = curl_multi_init();
            $handles = [];
            foreach ([
                [$this->webhookUrl(), http_build_query($notice)],
                [self::BASE . '?p=cobro-redsys/volver/' . $tx->hash . '&' . http_build_query($notice), null],
                [$this->webhookUrl(), http_build_query($notice)],
            ] as [$url, $body]) {
                $ch = curl_init($url);
                curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30]);
                if ($body !== null) {
                    curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
                }
                curl_multi_add_handle($multi, $ch);
                $handles[] = $ch;
            }
            do {
                curl_multi_exec($multi, $running);
                curl_multi_select($multi);
            } while ($running > 0);
            foreach ($handles as $ch) {
                curl_multi_remove_handle($multi, $ch);
            }
            curl_multi_close($multi);
            $this->assertSame(1, $this->successChildren($tx), "round $round");
        }
    }

    public function testT16SignedReturnBeforeNoticePays(): void
    {
        $order = $this->order();
        $tx = $this->start($order);
        [$status, , $location] = $this->http(self::BASE . '?p=cobro-redsys/volver/' . $tx->hash . '&' . http_build_query($this->notice($tx)));
        $this->assertSame(302, $status);
        $this->assertSame('https://shop.test/gracias', $location);
        $this->assertTrue($this->freshOrder($order)->getIsPaid());
    }

    public function testT17PlainReturnWaitsThenPaysAfterNotice(): void
    {
        $order = $this->order();
        $tx = $this->start($order);
        [$status, $body] = $this->http(self::BASE . '?p=cobro-redsys/volver/' . $tx->hash);
        $this->assertSame(200, $status);
        $this->assertStringContainsString('estado\\/' . $tx->hash, $body, 'The waiting page asks for the status');
        [, $json] = $this->http(self::BASE . '?p=cobro-redsys/estado/' . $tx->hash);
        $this->assertSame('pending', json_decode($json, true)['status']);

        $this->http($this->webhookUrl(), $this->notice($tx));
        [, $json] = $this->http(self::BASE . '?p=cobro-redsys/estado/' . $tx->hash);
        $data = json_decode($json, true);
        $this->assertSame('success', $data['status']);
        $this->assertSame('https://shop.test/gracias', $data['redirect']);
        $this->assertTrue($this->freshOrder($order)->getIsPaid());
    }

    public function testT18ForgedReturnDoesNotPay(): void
    {
        $order = $this->order();
        $tx = $this->start($order);
        $notice = $this->notice($tx);
        $notice['Ds_Signature'] = substr($notice['Ds_Signature'], 1) . 'A';
        [$status] = $this->http(self::BASE . '?p=cobro-redsys/volver/' . $tx->hash . '&' . http_build_query($notice));
        $this->assertSame(200, $status, 'Shown the waiting page, not the thank-you page');
        $this->assertFalse($this->freshOrder($order)->getIsPaid());
        $this->assertSame(0, $this->successChildren($tx));
    }

    public function testT19NotPaidReturnGoesBackToTheCart(): void
    {
        $order = $this->order();
        $tx = $this->start($order);
        $this->http($this->webhookUrl(), $this->notice($tx, '0184'));
        [$status, , $location] = $this->http(self::BASE . '?p=cobro-redsys/no-pagado/' . $tx->hash);
        $this->assertSame(302, $status);
        $this->assertSame('https://shop.test/carrito', $location);
        $this->assertFalse($this->freshOrder($order)->getIsPaid());
    }

    public function testUnknownReturnHashIsNotFound(): void
    {
        [$status] = $this->http(self::BASE . '?p=cobro-redsys/volver/' . str_repeat('a', 32));
        $this->assertSame(404, $status);
    }

    public function testNoticesOverTheRateLimitGet429(): void
    {
        $tx = $this->start($this->order());
        $cache = Craft::$app->getCache();
        $keys = [];
        foreach (['127.0.0.1', '::1'] as $ip) {
            $keys[] = $key = 'cobro-redsys-notices-' . md5($ip) . '-' . intdiv(time(), 60);
            $cache->set($key, RedsysGateway::NOTICES_PER_MINUTE, 120);
        }
        [$status] = $this->http($this->webhookUrl(), $this->notice($tx));
        foreach ($keys as $key) {
            $cache->delete($key);
        }
        $this->assertSame(429, $status);
        $this->assertSame('pending', $this->operationRow($tx->reference)['status']);
    }

    public function testWebhookRefusesGetAndOversizedBodies(): void
    {
        [$get] = $this->http($this->webhookUrl());
        [$big] = $this->http($this->webhookUrl(), ['Ds_MerchantParameters' => str_repeat('A', 20000)]);
        $this->assertSame(405, $get);
        $this->assertSame(413, $big);
    }

    public function testT59LogsHoldNoKeyNoParametersNoCardData(): void
    {
        $logs = glob(Craft::$app->getPath()->getLogPath() . '/*.log') ?: [];
        $this->assertNotEmpty($logs);
        $text = implode("\n", array_map('file_get_contents', $logs));
        $this->assertStringContainsString('Redsys notice for', $text, 'The notices of this run were logged');
        foreach (['sq7HjrUOBfKmC576ILgskD5srU870gJ7', 'Ds_MerchantParameters=', 'eyJEc', '4548810000000003', 'Ds_Card_Number'] as $secret) {
            $this->assertStringNotContainsString($secret, $text, $secret);
        }
        $responses = (new \craft\db\Query())->select('response')->from('{{%commerce_transactions}}')->where(['gatewayId' => $this->gateway()->id])->column();
        foreach ($responses as $response) {
            $this->assertStringNotContainsString('Ds_Card_Number', (string)$response);
        }
    }
}
