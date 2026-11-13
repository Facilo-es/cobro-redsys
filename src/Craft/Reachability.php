<?php

namespace facilo\cobroredsys\Craft;

use Craft;
use GuzzleHttp\ClientInterface;

/**
 * Can Redsys reach the shop? Redsys can't be asked, so this looks at the shop's own address (F8, T51):
 * private hosts and basic-auth mean the bank's notice never arrives.
 */
final class Reachability
{
    private const PRIVATE_SUFFIXES = ['.test', '.local', '.localhost', '.ddev.site', '.lndo.site', '.internal', '.lan'];

    private function __construct(
        public readonly string $host,
        public readonly bool $public,
        public readonly string $reason,
    ) {
    }

    public static function fromUrl(string $url): self
    {
        $parts = parse_url($url) ?: [];
        $host = strtolower($parts['host'] ?? '');
        if ($host === '' || $host === 'localhost' || !str_contains($host, '.') && !filter_var($host, FILTER_VALIDATE_IP)) {
            return new self($host, false, 'private');
        }
        foreach (self::PRIVATE_SUFFIXES as $suffix) {
            if (str_ends_with($host, $suffix)) {
                return new self($host, false, 'private');
            }
        }
        if (filter_var($host, FILTER_VALIDATE_IP) && !filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return new self($host, false, 'private');
        }
        if (isset($parts['user'])) {
            return new self($host, false, 'auth');
        }
        if (($parts['scheme'] ?? '') !== 'https') {
            return new self($host, false, 'http');
        }

        return new self($host, true, '');
    }

    /** Asks the shop's own address over the internet; a password prompt means Redsys gets the same. */
    public function probe(ClientInterface $client): self
    {
        if (!$this->public) {
            return $this;
        }
        try {
            $response = $client->request('GET', 'https://' . $this->host . '/', ['http_errors' => false, 'allow_redirects' => true]);
        } catch (\Throwable $e) {
            return new self($this->host, false, 'down');
        }
        if ($response->getStatusCode() === 401 || $response->hasHeader('WWW-Authenticate')) {
            return new self($this->host, false, 'auth');
        }
        if ($response->getStatusCode() >= 500) {
            return new self($this->host, false, 'down');
        }

        return $this;
    }

    public function message(): string
    {
        return match ($this->reason) {
            '' => Craft::t('cobro-redsys', 'Your shop answers from the internet ✓'),
            'auth' => Craft::t('cobro-redsys', 'Your site asks for a password ({host}). Redsys can’t notify your shop; payments will be confirmed only when the customer comes back.', ['host' => $this->host]),
            'http' => Craft::t('cobro-redsys', 'Your site doesn’t use HTTPS ({host}). Redsys needs a secure address to notify your shop.', ['host' => $this->host]),
            'down' => Craft::t('cobro-redsys', 'Your site didn’t answer ({host}). Redsys can’t notify your shop until it does.', ['host' => $this->host]),
            default => Craft::t('cobro-redsys', 'This address isn’t public ({host}). Redsys can’t notify your shop; payments will be confirmed only when the customer comes back.', ['host' => $this->host]),
        };
    }
}
