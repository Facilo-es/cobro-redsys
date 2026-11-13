<?php

namespace facilo\cobroredsys\Craft\assets;

use craft\web\AssetBundle;
use craft\web\assets\cp\CpAsset as CraftCpAsset;

/** The order receipt, setup guide and dashboard styles. Geist Mono is bundled: no request leaves the shop for fonts. */
class CpAsset extends AssetBundle
{
    public function init(): void
    {
        $this->sourcePath = '@cobro-redsys/web/assets/cp';
        $this->depends = [CraftCpAsset::class];
        $this->css = ['cp.css'];
        $this->js = ['cp.js'];
        parent::init();
    }
}
