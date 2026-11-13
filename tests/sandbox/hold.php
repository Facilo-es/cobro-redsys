<?php
// T43-T45 against Redsys's sandbox: captures (CAP = amount, empty = full) or releases (ACT=release) the latest held order.
// Run: ./craft exec 'require "/plugin/tests/sandbox/hold.php";' with ACT and CAP in the environment.

use craft\commerce\Plugin as Commerce;
use craft\commerce\records\Transaction as TxRecord;
use facilo\cobroredsys\Plugin;

$c = Commerce::getInstance();
$row = TxRecord::find()->where(['type' => 'authorize', 'status' => 'success'])->orderBy(['id' => SORT_DESC])->one();
if (!$row) {
    echo "NO HOLD\n";
    return;
}
$parent = $c->getTransactions()->getTransactionById($row->id);
echo "order {$parent->orderId} held {$parent->paymentAmount} ref {$parent->reference} canCapture " . ($parent->canCapture() ? 'yes' : 'no') . "\n";
if (getenv('ACT') === 'release') {
    $r = Plugin::getInstance()->settler->release($parent->getGateway(), (string)$parent->reference);
    echo 'RESULT ' . ($r->isSuccessful() ? 'success' : 'failed') . " code={$r->getCode()} message={$r->getMessage()}\n";
    return;
}
$cap = getenv('CAP');
Plugin::getInstance()->settler->captureAmount = $cap === false || $cap === '' ? null : (float)$cap;
$child = $c->getPayments()->captureTransaction($parent);
echo "RESULT {$child->status} amount={$child->paymentAmount} code={$child->code} message={$child->message}\n";
