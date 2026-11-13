<?php
// Craft tests boot the test shop's own Craft and Commerce, inside the cobro-craft container.
require '/app/bootstrap.php';
$app = require CRAFT_VENDOR_PATH . '/craftcms/cms/bootstrap/console.php';
require __DIR__ . '/Craft/CraftTestCase.php';
