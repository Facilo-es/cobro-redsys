<?php

namespace facilo\cobroredsys\Core\Redsys;

use facilo\cobroredsys\Core\Kit\MessageCatalog;

/**
 * Redsys response and SIS error codes in plain words: one line for the shop, a softer one for the customer.
 * Strings are English source text; the Craft side translates them with the plugin's message category.
 */
final class Codes implements MessageCatalog
{
    public const CODE_LIST_URL = 'https://pagosonline.redsys.es/desarrolladores-inicio/integrate-con-nosotros/codigos-de-respuesta/';

    private const C_DECLINED = "Your bank hasn't authorised the payment. Try another card or Bizum.";
    private const C_DECLINED_NO_BIZUM = "Your bank hasn't authorised the payment. Try another card.";
    private const C_PROBLEM = 'Something went wrong. Please try again.';
    private const C_GATEWAY = 'There was a problem with the payment gateway.';
    private const C_BIZUM = "Bizum isn't available right now. You can pay by card.";

    /** @var array<int|string,array{0:string,1:string}> code => [shop, customer]; PHP turns keys such as 9915 into ints */
    private const MAP = [
        '0101' => ['Card expired', 'Your card has expired. Try another one.'],
        '0102' => ['Card blocked by its bank', self::C_DECLINED],
        '0104' => ['Operation not allowed for this card', self::C_DECLINED],
        '0106' => ['Too many wrong PIN attempts', self::C_DECLINED],
        '0116' => ["Declined by the customer's bank (balance or limit)", self::C_DECLINED],
        '0118' => ['Card not registered', self::C_DECLINED],
        '0125' => ['Card not active yet', self::C_DECLINED],
        '0129' => ['Wrong CVV', "The security code isn't correct."],
        '0167' => ['Declined: suspected fraud', self::C_DECLINED],
        '0172' => ['Declined by the issuing bank, do not retry', self::C_DECLINED],
        '0173' => ['Declined: the customer should retry with different card details', self::C_DECLINED],
        '0174' => ['Declined by the issuing bank, retry in 72 hours', self::C_DECLINED],
        '0180' => ['Card brand not accepted by your terminal', self::C_DECLINED],
        '0184' => ['3-D Secure authentication failed', "We couldn't verify the payment with your bank."],
        '0190' => ["Declined by the customer's bank (balance or limit)", self::C_DECLINED],
        '0191' => ['Wrong expiry date', 'The expiry date is not correct.'],
        '0195' => ['The bank asked for strong authentication (SCA)', "We couldn't verify the payment with your bank."],
        '0202' => ['Card blocked: lost, stolen or fraud', self::C_DECLINED],
        '0904' => ['Terminal set up wrongly at the bank: call your bank', self::C_GATEWAY],
        '0909' => ['Redsys system error', self::C_PROBLEM],
        '0912' => ["The customer's bank isn't answering", self::C_DECLINED],
        '9912' => ["The customer's bank isn't answering", self::C_DECLINED],
        '0913' => ['Repeated order number', self::C_PROBLEM],
        '0944' => ['Session error', self::C_PROBLEM],
        '0950' => ['Refund not allowed for this payment', self::C_GATEWAY],
        '9064' => ['Wrong card number', 'The card number is not correct.'],
        '9078' => ['Payment type not allowed for this card', self::C_DECLINED],
        '9093' => ["Card doesn't exist", 'The card number is not correct.'],
        '9094' => ['Declined by international card networks', self::C_DECLINED],
        '9104' => ['Your terminal needs secure payments and the card has none', self::C_DECLINED],
        '9218' => ['Your terminal does not allow this type of operation', self::C_GATEWAY],
        '9253' => ['Card fails its check digit', 'The card number is not correct.'],
        '9256' => ['Your terminal cannot do holds (preauthorisations)', self::C_GATEWAY],
        '9257' => ['This card cannot be held (preauthorisation)', self::C_DECLINED],
        '9261' => ['Stopped by Redsys security limits', self::C_DECLINED],
        '9915' => ['The customer cancelled on the payment page', "You cancelled the payment. You haven't been charged."],
        '9997' => ['Another payment with the same card is in progress', 'That payment is already being processed.'],
        '9998' => ['Payment in progress: card details being requested', 'That payment is already being processed.'],
        '9999' => ["Payment in progress: sent to the customer's bank to authenticate", 'That payment is already being processed.'],
        'SIS0007' => ['Redsys could not read the message', self::C_GATEWAY],
        'SIS0015' => ['Currency not accepted by your terminal', "This payment method isn't available for this currency."],
        'SIS0016' => ['Currency not accepted by your terminal', "This payment method isn't available for this currency."],
        'SIS0018' => ['Terminal not found: check the merchant code and terminal', self::C_GATEWAY],
        'SIS0026' => ['Merchant code or terminal not found: check them', self::C_GATEWAY],
        'SIS0027' => ["Currency doesn't match the terminal", "This payment method isn't available for this currency."],
        'SIS0041' => ['Wrong signature: check the secret key', self::C_GATEWAY],
        'SIS0042' => ['Wrong signature: check the secret key', self::C_GATEWAY],
        'SIS0051' => ['Repeated order number (a new one is made on retry)', self::C_PROBLEM],
        'SIS0054' => ['An identical operation already exists', 'That payment is already being processed.'],
        'SIS0055' => ['An identical operation already exists', 'That payment is already being processed.'],
        'SIS0057' => ['Refund larger than the amount left to refund', self::C_GATEWAY],
        'SIS0058' => ["The capture doesn't match the hold", self::C_GATEWAY],
        'SIS0059' => ['Original payment not found for this capture', self::C_GATEWAY],
        'SIS0060' => ['A capture already exists for this hold', self::C_GATEWAY],
        'SIS0062' => ['Capture larger than the held amount', self::C_GATEWAY],
        'SIS0295' => ['Redsys took this as a repeat of an operation made moments ago: wait a minute and try again', self::C_GATEWAY],
        'SIS0063' => ['Wrong card number', 'The card number is not correct.'],
        'SIS0064' => ['Wrong card number', 'The card number is not correct.'],
        'SIS0065' => ['Wrong card number', 'The card number is not correct.'],
        'SIS0074' => ['Order number missing', self::C_GATEWAY],
        'SIS0078' => ['Payment method not available on your terminal', self::C_GATEWAY],
        'SIS0093' => ['Card not found', 'The card number is not correct.'],
        'SIS0112' => ['Operation type not allowed on your terminal', self::C_GATEWAY],
        'SIS0218' => ['Your terminal does not allow this type of operation', self::C_GATEWAY],
        'SIS0252' => ['Your terminal does not allow sending the card', self::C_GATEWAY],
        'SIS0253' => ['Card fails its check digit', 'The card number is not correct.'],
        'SIS0256' => ['Your terminal cannot do holds (preauthorisations)', self::C_GATEWAY],
        'SIS0257' => ['This card cannot be held (preauthorisation)', self::C_DECLINED],
        'SIS0261' => ['Stopped by Redsys security limits', self::C_DECLINED],
        'SIS0429' => ['Wrong signature version', self::C_GATEWAY],
        'SIS0432' => ['Merchant code or terminal not found: check them', self::C_GATEWAY],
        'SIS0434' => ['Rejected: operation not allowed', self::C_GATEWAY],
        'SIS0494' => ['Rejected: that order is already paid', 'That payment is already being processed.'],
        'SIS0569' => ['Bizum is not switched on in your terminal: ask your bank', self::C_BIZUM],
        'BIZ00009' => ['Over the Bizum limit set by the bank', self::C_BIZUM],
        'BIZ00202' => ['Bizum refused the payment', self::C_BIZUM],
    ];

    /** Bizum-related codes without their own line still read as Bizum problems. */
    private const BIZUM_DEFAULT = ['Bizum is not switched on in your terminal: ask your bank', self::C_BIZUM];

    public static function isSuccess(string $code, int $transactionType = 0): bool
    {
        if (!ctype_digit($code)) {
            return false;
        }
        $n = (int)$code;

        return match ($transactionType) {
            0, 1 => $n >= 0 && $n <= 99,
            2, 3 => $n === 900,
            9, 45 => $n === 400,
            default => false,
        };
    }

    public function shopMessage(string $code): array
    {
        $code = self::normalise($code);
        $entry = self::entry($code);
        if ($entry === null) {
            return ['Bank code {code}', ['code' => $code]];
        }

        return [$entry[0], []];
    }

    public function customerMessage(string $code, bool $bizumAvailable = true): string
    {
        $entry = self::entry(self::normalise($code));
        if ($entry === null) {
            return "The payment couldn't be completed. You haven't been charged. You can try again or choose another payment method.";
        }
        if (!$bizumAvailable && $entry[1] === self::C_DECLINED) {
            return self::C_DECLINED_NO_BIZUM;
        }

        return $entry[1];
    }

    /** @return list<string> */
    public static function knownCodes(): array
    {
        return array_map('strval', array_keys(self::MAP));
    }

    private static function entry(string $code): ?array
    {
        if (isset(self::MAP[$code])) {
            return self::MAP[$code];
        }
        if (str_starts_with($code, 'BIZ')) {
            return self::BIZUM_DEFAULT;
        }

        return null;
    }

    private static function normalise(string $code): string
    {
        $code = strtoupper(trim($code));
        if (ctype_digit($code)) {
            return str_pad(ltrim($code, '0') === '' ? '0' : ltrim($code, '0'), 4, '0', STR_PAD_LEFT);
        }

        return $code;
    }
}
