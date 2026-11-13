<?php

namespace facilo\cobroredsys\tests\Core;

use facilo\cobroredsys\Core\Redsys\Endpoints;
use facilo\cobroredsys\Core\Redsys\Parameters;
use facilo\cobroredsys\Core\Redsys\RestClient;
use facilo\cobroredsys\Core\Redsys\Signer;
use facilo\cobroredsys\Core\Redsys\Transport;
use facilo\cobroredsys\Core\Redsys\TransportTimeout;
use PHPUnit\Framework\TestCase;

final class RestClientTest extends TestCase
{
    private const ORDER = '264570032854';

    public function testRefundSignedByRedsysSucceeds(): void
    {
        $fake = $this->fake(fn() => $this->reply('0900'));
        $result = $this->client($fake)->send(RestClient::TYPE_REFUND, self::ORDER, 300, 'EUR', Endpoints::TEST_MERCHANT_CODE, '1');

        $this->assertTrue($result->success);
        $this->assertSame('0900', $result->code);
        $sent = Parameters::decode($fake->calls[0]['Ds_MerchantParameters']);
        $this->assertSame('3', Parameters::get($sent, 'DS_MERCHANT_TRANSACTIONTYPE'));
        $this->assertSame('300', Parameters::get($sent, 'DS_MERCHANT_AMOUNT'));
    }

    public function testT41TimeoutIsReportedOnceAndNeverRetried(): void
    {
        $fake = $this->fake(fn() => throw new TransportTimeout('timed out'));
        $result = $this->client($fake)->send(RestClient::TYPE_REFUND, self::ORDER, 300, 'EUR', Endpoints::TEST_MERCHANT_CODE, '1');

        $this->assertFalse($result->success);
        $this->assertTrue($result->timedOut);
        $this->assertCount(1, $fake->calls);
    }

    public function testForgedReplyIsRefused(): void
    {
        $fake = $this->fake(function() {
            $reply = $this->reply('0900');
            $body = json_decode($reply['body'], true);
            $body['Ds_Signature'] = (new Signer('Mk9m98IfEblmPfrpsawt7BmxObt98Jev'))->sign($body['Ds_MerchantParameters'], self::ORDER);

            return ['status' => 200, 'body' => json_encode($body)];
        });
        $result = $this->client($fake)->send(RestClient::TYPE_REFUND, self::ORDER, 300, 'EUR', Endpoints::TEST_MERCHANT_CODE, '1');

        $this->assertFalse($result->success);
        $this->assertSame('bad_signature', $result->code);
    }

    public function testRedsysErrorCodeIsPassedOn(): void
    {
        $fake = $this->fake(fn() => ['status' => 200, 'body' => '{"errorCode":"SIS0057"}']);
        $result = $this->client($fake)->send(RestClient::TYPE_REFUND, self::ORDER, 9900, 'EUR', Endpoints::TEST_MERCHANT_CODE, '1');

        $this->assertFalse($result->success);
        $this->assertSame('SIS0057', $result->code);
    }

    public function testReleaseSucceedsOn0400AndRefundDoesNot(): void
    {
        $release = $this->client($this->fake(fn() => $this->reply('0400')))->send(RestClient::TYPE_RELEASE, self::ORDER, 0, 'EUR', Endpoints::TEST_MERCHANT_CODE, '1');
        $refund = $this->client($this->fake(fn() => $this->reply('0400')))->send(RestClient::TYPE_REFUND, self::ORDER, 300, 'EUR', Endpoints::TEST_MERCHANT_CODE, '1');

        $this->assertTrue($release->success);
        $this->assertFalse($refund->success);
    }

    private function client(Transport $transport): RestClient
    {
        return new RestClient($transport, new Signer(Endpoints::TEST_SECRET_KEY), Endpoints::TEST);
    }

    /** @return array{status:int, body:string} a reply signed with the test key, as Redsys sends it */
    private function reply(string $code): array
    {
        $encoded = Parameters::encode(['Ds_Order' => self::ORDER, 'Ds_Response' => $code, 'Ds_Amount' => '300']);

        return ['status' => 200, 'body' => json_encode([
            'Ds_SignatureVersion' => Signer::V2,
            'Ds_MerchantParameters' => $encoded,
            'Ds_Signature' => (new Signer(Endpoints::TEST_SECRET_KEY))->sign($encoded, self::ORDER),
        ])];
    }

    private function fake(callable $answer): Transport
    {
        return new class($answer) implements Transport {
            public array $calls = [];

            public function __construct(private $answer)
            {
            }

            public function postJson(string $url, array $payload, int $timeoutSeconds): array
            {
                $this->calls[] = $payload;

                return ($this->answer)();
            }
        };
    }
}
