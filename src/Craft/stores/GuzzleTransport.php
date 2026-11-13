<?php

namespace facilo\cobroredsys\Craft\stores;

use Craft;
use facilo\cobroredsys\Core\Redsys\Transport;
use facilo\cobroredsys\Core\Redsys\TransportTimeout;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\TransferException;

class GuzzleTransport implements Transport
{
    public function postJson(string $url, array $payload, int $timeoutSeconds): array
    {
        try {
            $response = Craft::createGuzzleClient()->post($url, [
                'json' => $payload,
                'timeout' => $timeoutSeconds,
                'connect_timeout' => 10,
                'http_errors' => false,
            ]);
        } catch (ConnectException $e) {
            throw new TransportTimeout($e->getMessage(), 0, $e);
        } catch (TransferException $e) {
            throw new TransportTimeout($e->getMessage(), 0, $e);
        }

        return ['status' => $response->getStatusCode(), 'body' => (string)$response->getBody()];
    }
}
