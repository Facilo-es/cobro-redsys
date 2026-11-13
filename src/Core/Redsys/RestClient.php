<?php

namespace facilo\cobroredsys\Core\Redsys;

/**
 * Server-to-server operations on an earlier payment: capture (2), refund (3) and release (9).
 */
final class RestClient
{
    public const TYPE_CAPTURE = '2';
    public const TYPE_REFUND = '3';
    public const TYPE_RELEASE = '9';

    public function __construct(
        private readonly Transport $transport,
        private readonly Signer $signer,
        private readonly string $environment,
        private readonly int $timeoutSeconds = 30,
    ) {
    }

    public function send(string $type, string $order, int $amountMinor, string $currencyIso, string $merchantCode, string $terminal): RestResult
    {
        $fields = [
            'DS_MERCHANT_AMOUNT' => (string)$amountMinor,
            'DS_MERCHANT_ORDER' => $order,
            'DS_MERCHANT_MERCHANTCODE' => $merchantCode,
            'DS_MERCHANT_CURRENCY' => Parameters::currencyCode($currencyIso),
            'DS_MERCHANT_TRANSACTIONTYPE' => $type,
            'DS_MERCHANT_TERMINAL' => $terminal,
        ];
        $encoded = Parameters::encode($fields);
        $payload = [
            'Ds_SignatureVersion' => Signer::V2,
            'Ds_MerchantParameters' => $encoded,
            'Ds_Signature' => $this->signer->sign($encoded, $order),
        ];

        try {
            $response = $this->transport->postJson(Endpoints::rest($this->environment), $payload, $this->timeoutSeconds);
        } catch (TransportTimeout) {
            return new RestResult(false, true, null);
        }

        $body = json_decode($response['body'], true);
        if (!is_array($body)) {
            return new RestResult(false, false, null);
        }
        if (isset($body['errorCode'])) {
            return new RestResult(false, false, (string)$body['errorCode']);
        }
        $encodedReply = (string)($body['Ds_MerchantParameters'] ?? '');
        $params = Parameters::decode($encodedReply);
        $replyOrder = (string)(Parameters::get($params, 'Ds_Order') ?? $order);
        if (!$this->signer->verify($encodedReply, (string)($body['Ds_Signature'] ?? ''), $replyOrder, Signer::V2)) {
            return new RestResult(false, false, 'bad_signature');
        }
        $code = (string)(Parameters::get($params, 'Ds_Response') ?? '');

        return new RestResult(Codes::isSuccess($code, (int)$type), false, $code, $params);
    }
}
