<?php

namespace App\Support;

/**
 * Turns the TRUSTED_PROXIES setting into the list of proxies whose X-Forwarded-* headers the app trusts.
 *
 * The setting is a comma-separated list of IP addresses or ranges, "*" for any proxy, or the keyword
 * "cloudflare" for Cloudflare's published ranges. Keywords and addresses can be mixed, for example
 * "cloudflare,10.0.0.5".
 */
class TrustedProxies
{
    /**
     * Cloudflare's IP ranges, from https://www.cloudflare.com/ips-v4 and https://www.cloudflare.com/ips-v6
     * (checked 2026-11-30). Cloudflare rarely changes them, but check those pages when upgrading.
     *
     * @var list<string>
     */
    public const array Cloudflare = [
        '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18',
        '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17',
        '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
        '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32',
        '2a06:98c0::/29', '2c0f:f248::/32',
    ];

    /**
     * Parse the setting. Returns null when nothing should be trusted.
     *
     * @return '*'|list<string>|null
     */
    public static function parse(?string $setting): string|array|null
    {
        $entries = array_values(array_filter(array_map(trim(...), explode(',', (string) $setting)), fn (string $entry): bool => $entry !== ''));

        if ($entries === []) {
            return null;
        }

        if (in_array('*', $entries, true)) {
            return '*';
        }

        return array_values(array_unique(array_merge(...array_map(
            fn (string $entry): array => strtolower($entry) === 'cloudflare' ? self::Cloudflare : [$entry],
            $entries,
        ))));
    }
}
