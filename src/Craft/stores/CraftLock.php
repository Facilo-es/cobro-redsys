<?php

namespace facilo\cobroredsys\Craft\stores;

use Craft;
use facilo\cobroredsys\Core\Kit\Lock;

class CraftLock implements Lock
{
    public function acquire(string $name, int $timeoutSeconds = 10): bool
    {
        return Craft::$app->getMutex()->acquire($name, $timeoutSeconds);
    }

    public function release(string $name): void
    {
        Craft::$app->getMutex()->release($name);
    }
}
