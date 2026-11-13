<?php

namespace facilo\cobroredsys\models;

use craft\base\Model;

class Settings extends Model
{
    /** The shop has told us its bank switched Bizum on (setup guide, step 4). */
    public bool $bizumBankReady = false;

    /** Years to keep payment records before Utilities may clear them. Spain's accounting record period is 6. */
    public int $keepYears = 6;

    protected function defineRules(): array
    {
        return [
            [['keepYears'], 'integer', 'min' => 1, 'max' => 30],
        ];
    }
}
