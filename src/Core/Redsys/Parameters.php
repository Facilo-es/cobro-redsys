<?php

namespace facilo\cobroredsys\Core\Redsys;

/**
 * Builds, encodes and decodes Ds_MerchantParameters, and keeps every field within Redsys's lengths.
 */
final class Parameters
{
    public const MAX_NAME = 25;
    public const MAX_DESCRIPTION = 125;
    public const MAX_TITULAR = 60;

    /** ISO 4217 numeric codes for the currencies we let through. */
    public const CURRENCIES = [
        'EUR' => '978', 'USD' => '840', 'GBP' => '826', 'CHF' => '756', 'SEK' => '752', 'DKK' => '208',
        'NOK' => '578', 'PLN' => '985', 'CZK' => '203', 'HUF' => '348', 'RON' => '946', 'JPY' => '392',
    ];

    /** Redsys DS_MERCHANT_CONSUMERLANGUAGE codes, by language. */
    public const LANGUAGES = [
        'es' => '001', 'en' => '002', 'ca' => '003', 'fr' => '004', 'de' => '005', 'nl' => '006',
        'it' => '007', 'sv' => '008', 'pt' => '009', 'pl' => '011', 'gl' => '012', 'eu' => '013',
    ];

    /** Pay method codes sent in DS_MERCHANT_PAYMETHODS. */
    public const PAYMETHOD_CARD = 'C';
    public const PAYMETHOD_BIZUM = 'z';

    public static function currencyCode(string $iso): ?string
    {
        return self::CURRENCIES[strtoupper($iso)] ?? null;
    }

    public static function currencyIso(string $numeric): ?string
    {
        $iso = array_search($numeric, self::CURRENCIES, true);

        return $iso === false ? null : $iso;
    }

    /** Spanish locales get 001, any locale we don't know gets English. */
    public static function language(string $locale): string
    {
        $lang = strtolower(substr(str_replace('_', '-', $locale), 0, 2));

        return self::LANGUAGES[$lang] ?? self::LANGUAGES['es'];
    }

    /** Cuts to Redsys's length in characters, keeping accents (UTF-8). */
    public static function cut(string $text, int $length): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');

        return mb_substr($text, 0, $length, 'UTF-8');
    }

    /**
     * @param array<string,string|int|null> $fields DS_MERCHANT_* keys
     */
    public static function encode(array $fields): string
    {
        $clean = [];
        foreach ($fields as $key => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            $value = (string)$value;
            $value = match ($key) {
                'DS_MERCHANT_MERCHANTNAME' => self::cut($value, self::MAX_NAME),
                'DS_MERCHANT_PRODUCTDESCRIPTION' => self::cut($value, self::MAX_DESCRIPTION),
                'DS_MERCHANT_TITULAR' => self::cut($value, self::MAX_TITULAR),
                default => $value,
            };
            $clean[$key] = $value;
        }

        // SHA512_V2 needs Base64URL without padding here too; standard Base64 gets SIS0430 from Redsys.
        return Signer::base64Url((string)json_encode($clean, JSON_UNESCAPED_UNICODE));
    }

    /**
     * Decodes Ds_MerchantParameters from Base64 or Base64URL. Values arrive URL-encoded in notifications.
     *
     * @return array<string,string>
     */
    public static function decode(string $encoded): array
    {
        $json = base64_decode(strtr($encoded, '-_', '+/'), true);
        if ($json === false) {
            return [];
        }
        $data = json_decode($json, true);
        if (!is_array($data)) {
            return [];
        }
        $out = [];
        foreach ($data as $key => $value) {
            if (is_scalar($value)) {
                $out[(string)$key] = urldecode((string)$value);
            }
        }

        return $out;
    }

    /** Ds_Order in responses, DS_MERCHANT_ORDER in requests: any case. */
    public static function get(array $params, string $name): ?string
    {
        foreach ($params as $key => $value) {
            if (strcasecmp((string)$key, $name) === 0) {
                return (string)$value;
            }
        }

        return null;
    }

    /** Fills {reference} and {number} in the shop's description template. */
    public static function description(string $template, ?string $reference, string $number): string
    {
        $template = $template !== '' ? $template : 'Pedido {reference}';
        $reference = $reference ?: substr($number, 0, 7);

        return strtr($template, ['{reference}' => $reference, '{number}' => substr($number, 0, 7)]);
    }
}
