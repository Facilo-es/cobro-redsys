<?php
// T37-T41 against Redsys's sandbox: refunds the latest paid order of a gateway through Commerce's own refund service.
// Run: ./craft exec 'putenv("GW=redsys"); putenv("AMT=1.00"); require "/plugin/tests/sandbox/refund.php";'  (AMT empty = the rest)

use craft\commerce\Plugin as Commerce;
use craft\commerce\records\Transaction as TxRecord;

$c = Commerce::getInstance();
$gateway = $c->getGateways()->getGatewayByHandle(getenv('GW') ?: 'redsys');
$row = TxRecord::find()->where(['gatewayId' => $gateway->id, 'type' => 'purchase', 'status' => 'success'])->orderBy(['id' => SORT_DESC])->one();
if (!$row) {
    echo "NO PAID {$gateway->handle} ORDER\n";
    return;
}
$parent = $c->getTransactions()->getTransactionById($row->id);
$left = $parent->getRefundableAmount();
$amount = getenv('AMT') !== false && getenv('AMT') !== '' ? (float)getenv('AMT') : $left;
echo "order {$parent->orderId} paid {$parent->paymentAmount} refundable {$left} asking {$amount}\n";
try {
    $child = $c->getPayments()->refundTransaction($parent, $amount, 'sandbox test');
    echo "RESULT {$child->status} code={$child->code} message={$child->message}\n";
} catch (\Throwable $e) {
    echo 'REFUSED ' . get_class($e) . ': ' . $e->getMessage() . "\n";
}
echo 'refundable now ' . $c->getTransactions()->getTransactionById($row->id)->getRefundableAmount() . "\n";
