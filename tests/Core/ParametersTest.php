<?php

namespace facilo\cobroredsys\tests\Core;

use facilo\cobroredsys\Core\Kit\Money;
use facilo\cobroredsys\Core\Redsys\OrderNumber;
use facilo\cobroredsys\Core\Redsys\Parameters;
use PHPUnit\Framework\TestCase;

final class ParametersTest extends TestCase
{
    public function testT5OrderNumbersAreTwelveDigitsUniqueAndNeverReused(): void
    {
        $taken = [];
        $now = new \DateTimeImmutable('2026-11-12');
        for ($i = 0; $i < 100000; $i++) {
            $n = OrderNumber::generate(fn(string $o) => isset($taken[$o]), $now);
            $this->assertMatchesRegularExpression('/^26\d{10}$/', $n);
            $this->assertArrayNotHasKey($n, $taken);
            $taken[$n] = true;
        }
        // A failed payment keeps its row, so its number stays taken: the generator skips it.
        $failed = array_key_first($taken);
        $calls = 0;
        $next = OrderNumber::generate(function (string $o) use (&$calls, $failed, $taken) {
            $calls++;

            return $calls === 1 ? true : isset($taken[$o]);
        }, $now);
        $this->assertNotSame($failed, $next);
        $this->assertSame(2, $calls);
        $this->assertTrue(OrderNumber::isValid($next));
        $this->assertFalse(OrderNumber::isValid('123'));
    }

    public function testT6Amounts(): void
    {
        $this->assertSame(4995, Money::toMinor(49.95, 'EUR'));
        $this->assertSame(1, Money::toMinor(0.01, 'EUR'));
        $this->assertSame(500, Money::toMinor(500, 'JPY'));
        $this->assertSame(1999, Money::toMinor('19.99', 'EUR'));
        $this->assertSame(1015, Money::toMinor(10.15, 'EUR'));
        $this->assertSame(49.95, Money::fromMinor(4995, 'EUR'));
        $this->assertSame('978', Parameters::currencyCode('EUR'));
        $this->assertSame('392', Parameters::currencyCode('JPY'));
        $this->assertSame('EUR', Parameters::currencyIso('978'));
    }

    public function testT7LengthsCutWithAccentsKept(): void
    {
        $encoded = Parameters::encode([
            'DS_MERCHANT_MERCHANTNAME' => str_repeat('Almazara Luña ', 5),
            'DS_MERCHANT_PRODUCTDESCRIPTION' => str_repeat('Aceite de oliva virgen extra, cosecha temprana ', 5),
            'DS_MERCHANT_TITULAR' => str_repeat('María José Núñez Ibáñez ', 5),
            'DS_MERCHANT_ORDER' => '261234567890',
            'DS_MERCHANT_URLOK' => '',
        ]);
        $params = Parameters::decode($encoded);
        $this->assertSame(25, mb_strlen($params['DS_MERCHANT_MERCHANTNAME']));
        $this->assertSame(125, mb_strlen($params['DS_MERCHANT_PRODUCTDESCRIPTION']));
        $this->assertSame(60, mb_strlen($params['DS_MERCHANT_TITULAR']));
        $this->assertStringContainsString('Luña', $params['DS_MERCHANT_MERCHANTNAME']);
        $this->assertStringContainsString('Núñez', $params['DS_MERCHANT_TITULAR']);
        $this->assertTrue(mb_check_encoding($params['DS_MERCHANT_TITULAR'], 'UTF-8'));
        $this->assertArrayNotHasKey('DS_MERCHANT_URLOK', $params);
        $this->assertSame('261234567890', Parameters::get($params, 'ds_merchant_order'));
    }

    public function testT8LanguageForEachSiteLanguage(): void
    {
        $expected = [
            'es-ES' => '001', 'en-GB' => '002', 'en' => '002', 'ca' => '003', 'fr-FR' => '004', 'de' => '005',
            'nl' => '006', 'it' => '007', 'pt-PT' => '009', 'pl' => '011', 'gl' => '012', 'eu' => '013',
        ];
        foreach ($expected as $locale => $code) {
            $this->assertSame($code, Parameters::language($locale), $locale);
        }
        // A language Redsys lacks falls back to Spanish rather than failing.
        $this->assertSame('001', Parameters::language('ja'));
    }

    public function testEncodedParametersAreBase64UrlWithoutPadding(): void
    {
        $encoded = Parameters::encode([
            'DS_MERCHANT_MERCHANTURL' => 'https://tienda.es/?p=a&b=c',
            'DS_MERCHANT_PRODUCTDESCRIPTION' => 'Aceite ñ » ¿?',
        ]);
        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]+$/', $encoded);
        self::assertSame('Aceite ñ » ¿?', Parameters::decode($encoded)['DS_MERCHANT_PRODUCTDESCRIPTION']);
    }
}
