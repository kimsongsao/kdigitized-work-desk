<?php

use App\Support\TrustedProxies;

test('the trusted proxies setting is parsed', function (?string $setting, string|array|null $expected) {
    expect(TrustedProxies::parse($setting))->toBe($expected);
})->with([
    'not set' => [null, null],
    'empty' => [' , ', null],
    'any proxy' => ['10.0.0.1, *', '*'],
    'addresses' => ['10.0.0.1, 192.168.1.0/24', ['10.0.0.1', '192.168.1.0/24']],
    'cloudflare' => ['Cloudflare', TrustedProxies::Cloudflare],
    'cloudflare and an address' => ['cloudflare,10.0.0.5', [...TrustedProxies::Cloudflare, '10.0.0.5']],
]);
