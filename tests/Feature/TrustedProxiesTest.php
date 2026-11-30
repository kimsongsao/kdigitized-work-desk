<?php

/**
 * Boot the app with the given TRUSTED_PROXIES setting, which bootstrap/app.php reads from the environment.
 */
function bootWithTrustedProxies(string $setting): void
{
    putenv("TRUSTED_PROXIES={$setting}");
    test()->refreshApplication();
}

afterEach(function () {
    putenv('TRUSTED_PROXIES');
});

test('behind cloudflare, https and the visitor ip are taken from the forwarded headers', function () {
    bootWithTrustedProxies('cloudflare');

    $response = $this->withServerVariables(['REMOTE_ADDR' => '173.245.48.10'])
        ->withHeaders(['X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'workdesk-demo.kdigitized.com', 'X-Forwarded-Port' => '443', 'X-Forwarded-For' => '203.0.113.7'])
        ->get('/login');

    $response->assertOk()->assertSee('action="https://workdesk-demo.kdigitized.com/login"', escape: false);
    expect(request()->ip())->toBe('203.0.113.7');
});

test('forwarded headers from anyone other than a trusted proxy are ignored', function () {
    bootWithTrustedProxies('cloudflare');

    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.20'])
        ->withHeaders(['X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'evil.example', 'X-Forwarded-For' => '203.0.113.7'])
        ->get('/login')
        ->assertOk()
        ->assertDontSee('evil.example')
        ->assertDontSee('action="https://', escape: false);

    expect(request()->ip())->toBe('198.51.100.20');
});
