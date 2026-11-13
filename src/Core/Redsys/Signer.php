<?php

namespace facilo\cobroredsys\Core\Redsys;

/**
 * Signs and verifies Redsys messages.
 *
 * HMAC_SHA512_V2 is used to sign and verify. HMAC_SHA256_V1 is only verified,
 * because many terminals still send it on notifications.
 */
final class Signer
{
    public const V2 = 'HMAC_SHA512_V2';
    public const V1 = 'HMAC_SHA256_V1';

    public function __construct(private readonly string $secretKey)
    {
    }

    /**
     * The per-order key: AES-128-CBC of the order number, zero IV, PKCS#7 padding,
     * keyed with exactly 16 characters of the secret (cut, or right-padded with "0").
     */
    public function orderKey(string $order): string
    {
        $key = substr(str_pad($this->secretKey, 16, '0'), 0, 16);
        $cipher = openssl_encrypt($order, 'aes-128-cbc', $key, OPENSSL_RAW_DATA, str_repeat("\0", 16));
        if ($cipher === false) {
            throw new \RuntimeException('Could not derive the Redsys order key.');
        }

        return base64_encode($cipher);
    }

    public function sign(string $merchantParameters, string $order): string
    {
        $mac = hash_hmac('sha512', $merchantParameters, $this->orderKey($order), true);

        return self::base64Url($mac);
    }

    /** Legacy HMAC_SHA256_V1, verify only. */
    public function signV1(string $merchantParameters, string $order): string
    {
        $key = base64_decode($this->secretKey, true);
        if ($key === false || $key === '') {
            return '';
        }
        $padded = $order . str_repeat("\0", (8 - strlen($order) % 8) % 8);
        $cipher = openssl_encrypt($padded, 'des-ede3-cbc', $key, OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING, str_repeat("\0", 8));
        if ($cipher === false) {
            return '';
        }
        $mac = hash_hmac('sha256', $merchantParameters, $cipher, true);

        return self::base64Url($mac);
    }

    /**
     * Verifies a signed message. The order number comes from the decoded parameters
     * (Ds_Order or DS_MERCHANT_ORDER), so the caller passes it in.
     */
    public function verify(string $merchantParameters, string $signature, string $order, string $version): bool
    {
        if ($signature === '' || $order === '') {
            return false;
        }
        $expected = match ($version) {
            self::V2 => $this->sign($merchantParameters, $order),
            self::V1 => $this->signV1($merchantParameters, $order),
            default => '',
        };
        if ($expected === '') {
            return false;
        }

        return hash_equals($expected, self::normalise($signature));
    }

    public static function base64Url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    /** Redsys sends signatures in Base64 or Base64URL, with or without "=". */
    private static function normalise(string $signature): string
    {
        return rtrim(strtr(trim($signature), '+/', '-_'), '=');
    }
}
