<?php

namespace facilo\cobroredsys\tests\Core;

use facilo\cobroredsys\Core\Redsys\Codes;
use PHPUnit\Framework\TestCase;

final class CodesTest extends TestCase
{
    public function testT47EveryKnownCodeHasBothMessages(): void
    {
        $codes = new Codes();
        $this->assertGreaterThan(60, count(Codes::knownCodes()));
        foreach (Codes::knownCodes() as $code) {
            [$shop, $params] = $codes->shopMessage($code);
            $this->assertNotSame('', $shop, $code);
            $this->assertNotSame('Bank code {code}', $shop, $code);
            $this->assertNotSame('', $codes->customerMessage($code), $code);
        }
        foreach (['0190', '0180', '9915', 'SIS0051', 'BIZ00009', 'BIZ00202'] as $code) {
            $this->assertContains($code, Codes::knownCodes());
        }
        $this->assertTrue(Codes::isSuccess('0000'));
        $this->assertTrue(Codes::isSuccess('0099'));
        $this->assertFalse(Codes::isSuccess('0190'));
        $this->assertTrue(Codes::isSuccess('0900', 3));
        $this->assertFalse(Codes::isSuccess('0000', 3));
        $this->assertTrue(Codes::isSuccess('0400', 9));
        $this->assertFalse(Codes::isSuccess('SIS0051'));
    }

    public function testT48UnknownCodeGivesGenericMessages(): void
    {
        $codes = new Codes();
        $this->assertSame(['Bank code {code}', ['code' => '0777']], $codes->shopMessage('777'));
        $this->assertStringContainsString("haven't been charged", $codes->customerMessage('0777'));
    }

    public function testT49CustomerMessagesNeverShowRawCodes(): void
    {
        $codes = new Codes();
        foreach (array_merge(Codes::knownCodes(), ['0777', 'SIS9999', 'BIZ12345']) as $code) {
            foreach ([true, false] as $bizum) {
                $message = $codes->customerMessage($code, $bizum);
                $this->assertDoesNotMatchRegularExpression('/\b(SIS|BIZ)?\d{3,}\b/', $message, $code);
                if (!$bizum) {
                    $this->assertStringNotContainsString('Bizum', str_replace("Bizum isn't available", '', $message), $code);
                }
            }
        }
    }
}
