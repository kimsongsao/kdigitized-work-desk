<?php

namespace App\Services\Auth\Oidc;

use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Reads an identity provider's endpoints from its OpenID Connect discovery document.
 *
 * Issuer URLs are entered by company administrators and fetched by the server, so every URL
 * must be HTTPS on a public address, unless the installation allows private networks.
 */
class OidcDiscovery
{
    /**
     * The endpoints WorkDesk needs from the discovery document.
     *
     * @var list<string>
     */
    private const array RequiredEndpoints = ['authorization_endpoint', 'token_endpoint', 'userinfo_endpoint'];

    /**
     * @param  ?Closure(string): list<string>  $resolveHost  Looks up the IP addresses of a host name; DNS by default.
     */
    public function __construct(private ?Closure $resolveHost = null) {}

    /**
     * Get the provider's endpoints, cached for a while.
     *
     * @return array{issuer: string, authorization_endpoint: string, token_endpoint: string, userinfo_endpoint: string}
     *
     * @throws OidcException
     */
    public function endpoints(string $issuer): array
    {
        return Cache::remember($this->cacheKey($issuer), config('helpdesk.sso.discovery_cache_seconds'), fn (): array => $this->fetch($issuer));
    }

    /**
     * Fetch and check the discovery document now, bypassing and refreshing the cache.
     *
     * @return array{issuer: string, authorization_endpoint: string, token_endpoint: string, userinfo_endpoint: string}
     *
     * @throws OidcException
     */
    public function refresh(string $issuer): array
    {
        Cache::forget($this->cacheKey($issuer));

        return $this->endpoints($issuer);
    }

    /**
     * @return array{issuer: string, authorization_endpoint: string, token_endpoint: string, userinfo_endpoint: string}
     *
     * @throws OidcException
     */
    private function fetch(string $issuer): array
    {
        $issuer = rtrim($issuer, '/');
        $this->assertAllowedUrl($issuer);

        try {
            $response = Http::timeout(config('helpdesk.sso.timeout_seconds'))
                ->acceptJson()
                ->withoutRedirecting()
                ->get("{$issuer}/.well-known/openid-configuration");
        } catch (ConnectionException) {
            throw new OidcException(__('The identity provider could not be reached at :url.', ['url' => $issuer]));
        }

        $document = $response->successful() ? $response->json() : null;

        if (! is_array($document)) {
            throw new OidcException(__('No OpenID Connect settings were found at :url. Check the issuer URL.', ['url' => $issuer]));
        }

        if (rtrim((string) ($document['issuer'] ?? ''), '/') !== $issuer) {
            throw new OidcException(__('The identity provider says its issuer is :actual, not :expected.', ['actual' => $document['issuer'] ?? '—', 'expected' => $issuer]));
        }

        foreach (self::RequiredEndpoints as $key) {
            if (! is_string($document[$key] ?? null)) {
                throw new OidcException(__('The identity provider does not publish a :endpoint.', ['endpoint' => $key]));
            }

            $this->assertAllowedUrl($document[$key]);
        }

        return [
            'issuer' => $issuer,
            'authorization_endpoint' => $document['authorization_endpoint'],
            'token_endpoint' => $document['token_endpoint'],
            'userinfo_endpoint' => $document['userinfo_endpoint'],
        ];
    }

    /**
     * Only allow HTTPS URLs on public addresses, unless private networks are allowed for this installation.
     *
     * @throws OidcException
     */
    public function assertAllowedUrl(string $url): void
    {
        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = $parts['host'] ?? '';
        $allowPrivate = (bool) config('helpdesk.sso.allow_private_network');

        if ($host === '' || isset($parts['user']) || ! in_array($scheme, $allowPrivate ? ['https', 'http'] : ['https'], true)) {
            throw new OidcException(__('Identity provider addresses must start with https://.'));
        }

        if ($allowPrivate) {
            return;
        }

        $host = trim($host, '[]');
        $addresses = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : ($this->resolveHost ?? fn (string $name): array => gethostbynamel($name) ?: [])($host);

        foreach ($addresses as $address) {
            if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                throw new OidcException(__('The identity provider must be reachable on the public internet.'));
            }
        }
    }

    private function cacheKey(string $issuer): string
    {
        return 'oidc-discovery:'.sha1(rtrim($issuer, '/'));
    }
}
