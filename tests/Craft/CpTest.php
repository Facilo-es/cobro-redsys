<?php

namespace facilo\cobroredsys\tests\Craft;

use craft\db\Query;
use craft\helpers\Db;
use facilo\cobroredsys\Craft\Stats;
use facilo\cobroredsys\migrations\Install;

/** T55, T56, T60, T61: dashboard numbers, permissions on every CP action, and the retention clean-up. */
class CpTest extends CraftTestCase
{
    private const GATEWAYS = [9001, 9002];
    private const SITES = [1, 9];

    protected function tearDown(): void
    {
        \Craft::$app->getDb()->createCommand()->delete(Install::OPERATIONS, ['gatewayId' => [...self::GATEWAYS, 9100]])->execute();
        if (isset($this->jar) && is_file($this->jar)) {
            unlink($this->jar);
        }
        parent::tearDown();
    }

    /** Seeds 200 operations across two gateways, two sites, this month and last month. @return array<int, array> */
    private function seed(\DateTimeImmutable $now): array
    {
        mt_srand(75);
        $rows = [];
        $utc = new \DateTimeZone('UTC');
        $monthStart = $now->modify('first day of this month')->setTime(0, 0);
        for ($i = 0; $i < 200; $i++) {
            $lastMonth = $i % 5 === 0;
            $when = $lastMonth ? $monthStart->modify('-' . mt_rand(1, 27) . ' days') : $monthStart->modify('+' . mt_rand(0, (int)$now->format('j') - 1) . ' days')->setTime(mt_rand(0, 23), mt_rand(0, 59));
            if ($when > $now) {
                $when = $now->modify('-1 minute');
            }
            $type = [0, 0, 0, 0, 2, 3][mt_rand(0, 5)];
            $rows[] = [
                'gatewayId' => self::GATEWAYS[$i % 2], 'siteId' => self::SITES[intdiv($i, 2) % 2],
                'redsysOrder' => sprintf('9%011d', $i), 'type' => $type, 'amount' => mt_rand(100, 50000), 'currency' => 'EUR',
                'method' => mt_rand(0, 3) ? 'card' : 'bizum', 'status' => mt_rand(0, 4) ? 'success' : 'failed',
                'dsResponse' => mt_rand(0, 1) ? '0190' : '0180', 'test' => true,
                'dateCreated' => Db::prepareDateForDb($when->setTimezone($utc)), 'dateUpdated' => Db::prepareDateForDb($when->setTimezone($utc)),
                'uid' => \craft\helpers\StringHelper::UUID(), 'local' => $when,
            ];
        }
        $db = \Craft::$app->getDb();
        foreach ($rows as $row) {
            $db->createCommand()->insert(Install::OPERATIONS, array_diff_key($row, ['local' => 1]))->execute();
        }

        return $rows;
    }

    private function expected(array $rows, \DateTimeImmutable $now, ?int $gateway, ?int $site): array
    {
        $monthStart = $now->modify('first day of this month')->setTime(0, 0);
        $out = ['card' => 0, 'bizum' => 0, 'failed' => 0, 'attempts' => 0, 'refunds' => 0, 'refundAmount' => 0];
        foreach ($rows as $r) {
            if (($gateway && $r['gatewayId'] !== $gateway) || ($site && $r['siteId'] !== $site) || $r['local'] < $monthStart) {
                continue;
            }
            if (in_array($r['type'], [0, 2], true) && $r['status'] === 'success') {
                $out[$r['method']] += $r['amount'];
            }
            if ($r['type'] === 0) {
                $out['attempts']++;
                $out['failed'] += $r['status'] === 'failed' ? 1 : 0;
            }
            if ($r['type'] === 3 && $r['status'] === 'success') {
                $out['refunds']++;
                $out['refundAmount'] += $r['amount'];
            }
        }

        return $out;
    }

    public function testT55AndT56DashboardMatchesSeededOperations(): void
    {
        $zone = new \DateTimeZone(\Craft::$app->getTimeZone());
        $now = new \DateTimeImmutable('now', $zone);
        $rows = $this->seed($now);
        foreach ([[self::GATEWAYS[0], null], [self::GATEWAYS[1], null], [self::GATEWAYS[0], self::SITES[1]], [self::GATEWAYS[1], self::SITES[0]]] as [$gateway, $site]) {
            $stats = new Stats($gateway, $site, true, 'EUR', $now);
            $want = $this->expected($rows, $now, $gateway, $site);
            $paid = $stats->paidThisMonth();
            $failed = $stats->failedThisMonth();
            $refunds = $stats->refundsThisMonth();
            $label = "gateway $gateway site " . ($site ?? 'all');
            $this->assertSame([$want['card'], $want['bizum']], [$paid['card'], $paid['bizum']], $label);
            $this->assertSame([$want['failed'], $want['attempts']], [$failed['failed'], $failed['attempts']], $label);
            $this->assertSame([$want['refunds'], $want['refundAmount']], [$refunds['count'], $refunds['amount']], $label);
            $this->assertGreaterThan(0, $want['card'], 'The seed has real numbers to compare');
        }
        $lastMonth = (new Stats(self::GATEWAYS[0], null, true, 'EUR', $now))->paidLastMonth()['total'];
        $this->assertGreaterThan(0, $lastMonth, 'Last month is counted apart');
        $this->assertSame(0, (new Stats(self::GATEWAYS[0], null, false, 'EUR', $now))->paidThisMonth()['total'], 'Live numbers leave test payments out');
    }

    public function testReasonsThatReadTheSameAreCountedOnce(): void
    {
        $db = \Craft::$app->getDb();
        $now = new \DateTimeImmutable('now', new \DateTimeZone(\Craft::$app->getTimeZone()));
        $when = Db::prepareDateForDb($now->modify('-1 minute'));
        foreach (['0116', '0190', '0190', '0184'] as $i => $code) {
            $db->createCommand()->insert(Install::OPERATIONS, [
                'gatewayId' => 9200, 'redsysOrder' => sprintf('92%010d', $i), 'type' => 0, 'amount' => 100, 'currency' => 'EUR',
                'status' => 'failed', 'dsResponse' => $code, 'test' => true, 'dateCreated' => $when, 'dateUpdated' => $when, 'uid' => \craft\helpers\StringHelper::UUID(),
            ])->execute();
        }
        try {
            $reasons = (new Stats(9200, null, true, 'EUR', $now))->topReasons();
            $this->assertSame([['code' => '0190', 'count' => 3], ['code' => '0184', 'count' => 1]], $reasons);
        } finally {
            $db->createCommand()->delete(Install::OPERATIONS, ['gatewayId' => 9200])->execute();
        }
    }

    private function oldAndNewRows(): array
    {
        $db = \Craft::$app->getDb();
        $ids = [];
        foreach (['-7 years', '-5 years', '-1 day'] as $i => $age) {
            $when = Db::prepareDateForDb(new \DateTimeImmutable($age));
            $db->createCommand()->insert(Install::OPERATIONS, [
                'gatewayId' => 9100, 'redsysOrder' => sprintf('8%011d', $i), 'type' => 0, 'amount' => 100, 'currency' => 'EUR',
                'status' => 'success', 'test' => true, 'dateCreated' => $when, 'dateUpdated' => $when, 'uid' => \craft\helpers\StringHelper::UUID(),
            ])->execute();
            $ids[$age] = (int)$db->getLastInsertID();
        }

        return $ids;
    }

    public function testT60EveryCpActionRefusesAnonymousVisitors(): void
    {
        $ids = $this->oldAndNewRows();
        foreach (['guide', 'dashboard', 'test-payment', 'bank-ready', 'clean-up', 'add-bizum', 'go-live', 'check-reachable', 'capture', 'release'] as $action) {
            [$status, $body] = $this->cp('actions/cobro-redsys/cp/' . $action, ['keepYears' => 1, 'method' => 'card'], ['Accept: application/json']);
            $this->assertContains($status, [302, 400, 403], "$action: $status");
        }
        $this->assertSame(3, (int)(new Query())->from(Install::OPERATIONS)->where(['id' => array_values($ids)])->count(), 'Nothing was deleted');
        $this->assertSame(1, (int)(new Query())->from(Install::OPERATIONS)->where(['id' => $ids['-7 years']])->count());
    }

    public function testT61RetentionCleanUpDeletesOnlyOlderRows(): void
    {
        $ids = $this->oldAndNewRows();
        $csrf = $this->login();
        [$status, $body] = $this->cp('actions/cobro-redsys/cp/clean-up', ['keepYears' => 99, 'CRAFT_CSRF_TOKEN' => $csrf], ['Accept: application/json']);
        $this->assertNotSame(200, $status, 'Out-of-range years are refused');
        $this->assertSame(3, (int)(new Query())->from(Install::OPERATIONS)->where(['id' => array_values($ids)])->count());

        [$status, $body] = $this->cp('actions/cobro-redsys/cp/clean-up', ['keepYears' => 6, 'CRAFT_CSRF_TOKEN' => $csrf], ['Accept: application/json']);
        $this->assertSame(200, $status, $body);
        $left = (new Query())->select('id')->from(Install::OPERATIONS)->where(['id' => array_values($ids)])->column();
        $this->assertEqualsCanonicalizing([$ids['-5 years'], $ids['-1 day']], array_map('intval', $left));
        \Craft::$app->getPlugins()->getPlugin('cobro-redsys'); // settings were saved
        $this->assertSame(6, \facilo\cobroredsys\Plugin::getInstance()->getSettings()->keepYears);
        [$status, $html] = $this->cp('utilities/cobro-redsys-records');
        $this->assertSame(200, $status, $html);
        $this->assertStringContainsString('cobro-redsys/cp/clean-up', $html, 'The utility shows the clean-up form');
    }
}
