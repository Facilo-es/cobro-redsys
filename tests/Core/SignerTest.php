<?php

namespace facilo\cobroredsys\tests\Core;

use facilo\cobroredsys\Core\Redsys\Endpoints;
use facilo\cobroredsys\Core\Redsys\Signer;
use PHPUnit\Framework\TestCase;

final class SignerTest extends TestCase
{
    // Redsys's documented example ("Firmar una operación"), test terminal key.
    private const PARAMS = 'eyJEU19NRVJDSEFOVF9BTU9VTlQiOiI5OTkiLCJEU19NRVJDSEFOVF9PUkRFUiI6IjEyMzQ1Njc4OTAiLCJEU19NRVJDSEFOVF9NRVJDSEFOVENPREUiOiI5OTkwMDg4ODEiLCJEU19NRVJDSEFOVF9DVVJSRU5DWSI6Ijk3OCIsIkRTX01FUkNIQU5UX1RSQU5TQUNUSU9OVFlQRSI6IjAiLCJEU19NRVJDSEFOVF9URVJNSU5BTCI6IjEiLCJEU19NRVJDSEFOVF9NRVJDSEFOVFVSTCI6Imh0dHA6XC9cL3d3dy5wcnVlYmEuY29tXC91cmxOb3RpZmljYWNpb24ucGhwIiwiRFNfTUVSQ0hBTlRfVVJMT0siOiJodHRwOlwvXC93d3cucHJ1ZWJhLmNvbVwvdXJsT0sucGhwIiwiRFNfTUVSQ0hBTlRfVVJMS08iOiJodHRwOlwvXC93d3cucHJ1ZWJhLmNvbVwvdXJsS08ucGhwIn0';
    private const SIGNATURE = 'Vjo02eSWq249IeZZp3R-ArFnGLhKY0OuzDDlx1BuVtZDC2yhczA7_11uZhsYzLZBCMFAz8u8uzGDX3AErHKmmw';

    // HMAC_SHA256_V1 vectors from the go-redsys-api test suite (port of Redsys's own library).
    private const V1_KEY = 'Mk9m98IfEblmPfrpsawt7BmxObt98Jev';
    private const V1_PARAMS = 'eyJEU19NRVJDSEFOVF9BTU9VTlQiOiIxNDUiLCJEU19NRVJDSEFOVF9PUkRFUiI6IjEiLCJEU19NRVJDSEFOVF9NRVJDSEFOVENPREUiOiI5OTkwMDg4ODEiLCJEU19NRVJDSEFOVF9DVVJSRU5DWSI6Ijk3OCIsIkRTX01FUkNIQU5UX1RSQU5TQUNUSU9OVFlQRSI6IjAiLCJEU19NRVJDSEFOVF9URVJNSU5BTCI6Ijg3MSIsIkRTX01FUkNIQU5UX01FUkNIQU5UVVJMIjoiIiwiRFNfTUVSQ0hBTlRfVVJMT0siOiIiLCJEU19NRVJDSEFOVF9VUkxLTyI6IiJ9';
    private const V1_SIGNATURE = '3TEI5WyvHf1D/whByt1ENgFH/HPIP9UFuB6LkCYgj+E=';
    private const V1_PARAMS_B = 'eyJEc19NZXJjaGFudF9NZXJjaGFudENvZGUiOiI5OTkwMDg4ODEiLCJEc19NZXJjaGFudF9UZXJtaW5hbCI6Ijg3MSIsIkRzX01lcmNoYW50X1RyYW5zYWN0aW9uVHlwZSI6IjAiLCJEc19NZXJjaGFudF9BbW91bnQiOiIxNDUiLCJEc19NZXJjaGFudF9DdXJyZW5jeSI6Ijk3OCIsIkRzX01lcmNoYW50X09yZGVyIjoiMSJ9';
    private const V1_SIGNATURE_B = 'FyetupQY42l5OuaBpazgN//z9veH6txWsUiYIAKE4FY=';

    public function testT1PerOrderKey(): void
    {
        $this->assertSame('RWt3/IPTzYRMXsQtkiGRKg==', (new Signer(Endpoints::TEST_SECRET_KEY))->orderKey('1234567890'));
    }

    public function testT2DocumentedSignature(): void
    {
        $this->assertSame(self::SIGNATURE, (new Signer(Endpoints::TEST_SECRET_KEY))->sign(self::PARAMS, '1234567890'));
    }

    public function testT3VerifyAcceptsAndRejectsOneChangedCharacter(): void
    {
        $signer = new Signer(Endpoints::TEST_SECRET_KEY);
        $this->assertTrue($signer->verify(self::PARAMS, self::SIGNATURE, '1234567890', Signer::V2));
        // Standard base64 with padding, as some banks send it, is the same signature.
        $standard = base64_encode(base64_decode(strtr(self::SIGNATURE, '-_', '+/')));
        $this->assertTrue($signer->verify(self::PARAMS, $standard, '1234567890', Signer::V2));

        $changed = self::SIGNATURE;
        $changed[10] = $changed[10] === 'A' ? 'B' : 'A';
        $this->assertFalse($signer->verify(self::PARAMS, $changed, '1234567890', Signer::V2));
        $this->assertFalse($signer->verify(self::PARAMS . 'x', self::SIGNATURE, '1234567890', Signer::V2));
        $this->assertFalse($signer->verify(self::PARAMS, self::SIGNATURE, '1234567891', Signer::V2));
        $this->assertFalse((new Signer('another-key-another-key-12345678'))->verify(self::PARAMS, self::SIGNATURE, '1234567890', Signer::V2));
        $this->assertFalse($signer->verify(self::PARAMS, '', '1234567890', Signer::V2));
        $this->assertFalse($signer->verify(self::PARAMS, self::SIGNATURE, '1234567890', 'HMAC_MD5'));
    }

    public function testT4Sha256V1LibraryVectors(): void
    {
        $signer = new Signer(self::V1_KEY);
        $this->assertTrue($signer->verify(self::V1_PARAMS, self::V1_SIGNATURE, '1', Signer::V1));
        $this->assertTrue($signer->verify(self::V1_PARAMS_B, self::V1_SIGNATURE_B, '1', Signer::V1));
        $this->assertFalse($signer->verify(self::V1_PARAMS, self::V1_SIGNATURE_B, '1', Signer::V1));
        $this->assertFalse($signer->verify(self::V1_PARAMS, self::V1_SIGNATURE, '2', Signer::V1));
    }
}
