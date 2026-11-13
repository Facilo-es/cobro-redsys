<?php

namespace facilo\cobroredsys\Craft\utilities;

use Craft;
use craft\base\Utility;
use craft\db\Query;
use craft\helpers\Db;
use facilo\cobroredsys\migrations\Install;
use facilo\cobroredsys\Plugin;

/** Utilities → Cobro Redsys records: clears payment records older than the shop's retention. */
class Retention extends Utility
{
    public static function displayName(): string
    {
        return Craft::t('cobro-redsys', 'Cobro Redsys records');
    }

    public static function id(): string
    {
        return 'cobro-redsys-records';
    }

    public static function icon(): ?string
    {
        return 'receipt';
    }

    public static function cutoff(int $years): \DateTimeImmutable
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->modify('-' . max(1, $years) . ' years');
    }

    public static function countOlderThan(int $years): int
    {
        return (int)(new Query())->from(Install::OPERATIONS)
            ->where(['<', 'dateCreated', Db::prepareDateForDb(self::cutoff($years))])
            ->count();
    }

    public static function contentHtml(): string
    {
        $years = Plugin::getInstance()->getSettings()->keepYears;

        return Craft::$app->getView()->renderTemplate('cobro-redsys/_utility/retention', [
            'years' => $years,
            'old' => self::countOlderThan($years),
            'total' => (int)(new Query())->from(Install::OPERATIONS)->count(),
        ]);
    }
}
