<?php

namespace facilo\cobroredsys\Craft;

use Craft;
use craft\db\Query;
use craft\helpers\Db;
use facilo\cobroredsys\Core\Kit\Operation;
use facilo\cobroredsys\Core\Redsys\Codes;
use facilo\cobroredsys\migrations\Install;

/** The numbers on the payments dashboard. Amounts are in minor units of one currency. */
class Stats
{
    private const PAYMENT = 0;
    private const HOLD = 1;
    private const CAPTURE = 2;
    private const REFUND = 3;
    private const RELEASE = 9;

    private \DateTimeZone $zone;

    public function __construct(
        private ?int $gatewayId = null,
        private ?int $siteId = null,
        private ?bool $test = null,
        private string $currency = 'EUR',
        private ?\DateTimeImmutable $now = null,
    ) {
        $this->zone = new \DateTimeZone(Craft::$app->getTimeZone());
        $this->now = ($now ?? new \DateTimeImmutable('now'))->setTimezone($this->zone);
        if ($this->test === null) {
            // Until the first real payment, the dashboard shows test payments so the shop sees it working.
            $this->test = !$this->base()->andWhere(['test' => false])->exists();
        }
    }

    public function showsTest(): bool
    {
        return (bool)$this->test;
    }

    /** @return array{card:int,bizum:int,total:int} */
    public function paidToday(): array
    {
        return $this->paid($this->now->setTime(0, 0), $this->now->setTime(0, 0)->modify('+1 day'));
    }

    /** @return array{card:int,bizum:int,total:int} */
    public function paidThisMonth(): array
    {
        return $this->paid($this->monthStart(0), $this->monthStart(1));
    }

    /** @return array{card:int,bizum:int,total:int} */
    public function paidLastMonth(): array
    {
        return $this->paid($this->monthStart(-1), $this->monthStart(0));
    }

    /** @return array{failed:int,attempts:int,rate:float} */
    public function failedThisMonth(): array
    {
        $rows = $this->month()
            ->select(['status', 'n' => 'COUNT(*)'])
            ->andWhere(['type' => [self::PAYMENT, self::HOLD]])
            ->andWhere(['status' => [Operation::STATUS_SUCCESS, Operation::STATUS_FAILED]])
            ->groupBy(['status'])
            ->pairs();
        $failed = (int)($rows[Operation::STATUS_FAILED] ?? 0);
        $attempts = $failed + (int)($rows[Operation::STATUS_SUCCESS] ?? 0);

        return ['failed' => $failed, 'attempts' => $attempts, 'rate' => $attempts ? $failed / $attempts : 0.0];
    }

    /** Codes that read the same to the shop (0116 and 0190, say) count as one reason. @return array<int, array{code:string,count:int}> */
    public function topReasons(int $limit = 5): array
    {
        $rows = $this->month()
            ->select(['code' => 'dsResponse', 'n' => 'COUNT(*)'])
            ->andWhere(['type' => [self::PAYMENT, self::HOLD], 'status' => Operation::STATUS_FAILED])
            ->groupBy(['dsResponse'])
            ->orderBy(['n' => SORT_DESC, 'dsResponse' => SORT_ASC])
            ->all();
        $codes = new Codes();
        $reasons = [];
        foreach ($rows as $r) {
            $key = serialize($codes->shopMessage((string)$r['code']));
            $reasons[$key] ??= ['code' => (string)$r['code'], 'count' => 0];
            $reasons[$key]['count'] += (int)$r['n'];
        }
        $reasons = array_values($reasons);
        usort($reasons, fn($a, $b) => $b['count'] <=> $a['count'] ?: strcmp($a['code'], $b['code']));

        return array_slice($reasons, 0, $limit);
    }

    /** @return array{count:int,amount:int} */
    public function refundsThisMonth(): array
    {
        $row = $this->month()
            ->select(['n' => 'COUNT(*)', 'total' => 'SUM([[amount]])'])
            ->andWhere(['type' => self::REFUND, 'status' => Operation::STATUS_SUCCESS])
            ->one();

        return ['count' => (int)($row['n'] ?? 0), 'amount' => (int)($row['total'] ?? 0)];
    }

    /** Holds still open that run out within the next days. @return Operation[] */
    public function holdsExpiring(int $days = 7): array
    {
        $closed = (new Query())->select(['redsysOrder'])->from(Install::OPERATIONS)
            ->where(['type' => [self::CAPTURE, self::RELEASE], 'status' => Operation::STATUS_SUCCESS]);
        $utc = new \DateTimeZone('UTC');
        $rows = $this->base()
            ->select('*')
            ->andWhere(['type' => self::HOLD, 'status' => Operation::STATUS_SUCCESS])
            ->andWhere(['not in', 'redsysOrder', $closed])
            ->andWhere(['>=', 'heldUntil', Db::prepareDateForDb($this->now->setTimezone($utc))])
            ->andWhere(['<', 'heldUntil', Db::prepareDateForDb($this->now->modify("+{$days} days")->setTimezone($utc))])
            ->orderBy(['heldUntil' => SORT_ASC])
            ->all();

        return array_map([stores\DbOperationStore::class, 'toOperation'], $rows);
    }

    public function rejectedThisMonth(): int
    {
        $utc = new \DateTimeZone('UTC');
        $query = (new Query())->from(Install::REJECTED)
            ->where(['>=', 'dateCreated', Db::prepareDateForDb($this->monthStart(0)->setTimezone($utc))])
            ->andWhere(['<', 'dateCreated', Db::prepareDateForDb($this->monthStart(1)->setTimezone($utc))]);
        if ($this->gatewayId) {
            $query->andWhere(['gatewayId' => $this->gatewayId]);
        }
        if ($this->siteId) {
            $query->andWhere(['siteId' => $this->siteId]);
        }

        return (int)$query->count();
    }

    /** Payments and captures in [from, to), split by method. Holds count once captured. */
    private function paid(\DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $rows = $this->between($from, $to)
            ->select(['method', 'total' => 'SUM([[amount]])'])
            ->andWhere(['type' => [self::PAYMENT, self::CAPTURE], 'status' => Operation::STATUS_SUCCESS])
            ->groupBy(['method'])
            ->pairs();
        $card = (int)($rows['card'] ?? 0);
        $bizum = (int)($rows['bizum'] ?? 0);

        return ['card' => $card, 'bizum' => $bizum, 'total' => $card + $bizum];
    }

    private function month(): Query
    {
        return $this->between($this->monthStart(0), $this->monthStart(1));
    }

    private function between(\DateTimeImmutable $from, \DateTimeImmutable $to): Query
    {
        $utc = new \DateTimeZone('UTC');

        return $this->base()
            ->andWhere(['>=', 'dateCreated', Db::prepareDateForDb($from->setTimezone($utc))])
            ->andWhere(['<', 'dateCreated', Db::prepareDateForDb($to->setTimezone($utc))]);
    }

    private function base(): Query
    {
        $query = (new Query())->from(Install::OPERATIONS)->where(['currency' => $this->currency]);
        if ($this->test !== null) {
            $query->andWhere(['test' => $this->test]);
        }
        if ($this->gatewayId) {
            $query->andWhere(['gatewayId' => $this->gatewayId]);
        }
        if ($this->siteId) {
            $query->andWhere(['siteId' => $this->siteId]);
        }

        return $query;
    }

    private function monthStart(int $offset): \DateTimeImmutable
    {
        return $this->now->modify('first day of this month')->setTime(0, 0)->modify(sprintf('%+d months', $offset));
    }
}
