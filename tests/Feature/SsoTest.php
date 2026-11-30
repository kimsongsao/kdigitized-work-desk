<?php

use App\Enums\Plan;
use App\Models\Organization;
use App\Models\Role;
use App\Models\SocialAccount;
use App\Models\SsoConnection;
use App\Models\User;
use App\Services\Auth\Oidc\OidcDiscovery;
use App\Support\Tenancy;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

const Issuer = 'https://sso.acme.test/realms/acme';

/**
 * Fake a Keycloak realm that signs in the person with the given claims.
 *
 * @param  array<string, mixed>  $claims
 */
function fakeIdentityProvider(array $claims = [], ?string $issuer = null): void
{
    $issuer ??= Issuer;

    Http::fake([
        "{$issuer}/.well-known/openid-configuration" => Http::response([
            'issuer' => $issuer,
            'authorization_endpoint' => "{$issuer}/protocol/openid-connect/auth",
            'token_endpoint' => "{$issuer}/protocol/openid-connect/token",
            'userinfo_endpoint' => "{$issuer}/protocol/openid-connect/userinfo",
        ]),
        "{$issuer}/protocol/openid-connect/token" => Http::response(['access_token' => 'access-token', 'token_type' => 'Bearer', 'expires_in' => 300]),
        "{$issuer}/protocol/openid-connect/userinfo" => Http::response([
            'sub' => 'f3b1c2d4-0000-4000-8000-000000000001',
            'email' => 'sophea@acme.test',
            'email_verified' => true,
            'name' => 'Sophea Chan',
            ...$claims,
        ]),
    ]);
}

/**
 * Go through the redirect to the identity provider and come back with a code.
 */
function signInWithSso(Organization $organization, ?string $state = null): TestResponse
{
    test()->get(route('sso.redirect', $organization));

    return test()->get(route('sso.callback', ['code' => 'auth-code', 'state' => $state ?? session('state')]));
}

beforeEach(function () {
    // Test host names resolve to a public address, so no test depends on real DNS.
    $this->app->instance(OidcDiscovery::class, new OidcDiscovery(fn (string $host): array => ['93.184.216.34']));
    SsoConnection::factory()->create(['issuer' => Issuer]);
});

test('the redirect sends people to the identity provider with PKCE', function () {
    fakeIdentityProvider();

    $response = $this->get(route('sso.redirect', $this->organization));

    $location = $response->headers->get('Location');
    parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

    expect($location)->toStartWith(Issuer.'/protocol/openid-connect/auth?')
        ->and($query)->toMatchArray(['client_id' => 'workdesk', 'redirect_uri' => route('sso.callback'), 'response_type' => 'code', 'scope' => 'openid email profile', 'code_challenge_method' => 'S256'])
        ->and($query['state'])->toBe(session('state'))
        ->and(session('sso_organization_id'))->toBe($this->organization->id);
});

test('a first sign-in creates an account in the company with the default role', function () {
    fakeIdentityProvider();

    signInWithSso($this->organization)->assertRedirect(route('dashboard'));

    $user = User::where('email', 'sophea@acme.test')->sole();
    $this->assertAuthenticatedAs($user);
    expect($user)->organization_id->toBe($this->organization->id)
        ->name->toBe('Sophea Chan')
        ->email_verified_at->not->toBeNull()
        ->and($user->role->is(Role::defaultFor($this->organization->id)))->toBeTrue()
        ->and($user->socialAccounts()->sole()->provider_id)->toBe($this->organization->id.':f3b1c2d4-0000-4000-8000-000000000001');

    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/token') && $request['client_secret'] !== null && $request['code_verifier'] !== null);
});

test('a returning person signs in to the same account even after their email changed', function () {
    fakeIdentityProvider();
    signInWithSso($this->organization);
    $user = User::where('email', 'sophea@acme.test')->sole();
    auth()->logout();

    fakeIdentityProvider(['email' => 'sophea.chan@acme.test']);
    signInWithSso($this->organization)->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($user);
    expect(User::where('email', 'sophea.chan@acme.test')->exists())->toBeFalse()
        ->and($user->socialAccounts()->count())->toBe(1);
});

test('an existing account in the company is linked by its email', function () {
    $existing = User::factory()->agent()->create(['email' => 'sophea@acme.test']);
    fakeIdentityProvider(['email' => 'Sophea@ACME.test']);

    signInWithSso($this->organization)->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($existing);
    expect($existing->socialAccounts()->where('provider', SsoConnection::Provider)->exists())->toBeTrue();
});

test('an identity provider cannot sign in to an account of another company', function () {
    app(Tenancy::class)->runAs(Organization::factory()->create(), fn () => User::factory()->create(['email' => 'sophea@acme.test']));
    fakeIdentityProvider();

    signInWithSso($this->organization)
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors(['social' => 'This email address belongs to another WorkDesk workspace.']);

    $this->assertGuest();
});

test('deactivated accounts cannot sign in with sso', function () {
    User::factory()->inactive()->create(['email' => 'sophea@acme.test']);
    fakeIdentityProvider();

    signInWithSso($this->organization)->assertSessionHasErrors(['social' => 'Your account has been deactivated.']);

    $this->assertGuest();
});

test('a callback with the wrong state is refused', function () {
    fakeIdentityProvider();

    signInWithSso($this->organization, state: 'forged')->assertRedirect(route('login'))->assertSessionHasErrors('social');

    $this->assertGuest();
    expect(SocialAccount::count())->toBe(0);
});

test('an identity without an email cannot create an account', function () {
    fakeIdentityProvider(['email' => null]);

    signInWithSso($this->organization)->assertSessionHasErrors('social');

    $this->assertGuest();
});

test('sso is unavailable when it is switched off or not in the plan', function () {
    fakeIdentityProvider();
    SsoConnection::sole()->update(['is_enabled' => false]);
    $this->get(route('sso.redirect', $this->organization))->assertNotFound();

    SsoConnection::sole()->update(['is_enabled' => true]);
    $this->organization->forceFill(['plan' => Plan::Business])->save();
    $this->get(route('sso.redirect', $this->organization))->assertNotFound();
});

test('a work email finds its company', function () {
    $this->organization->update(['allowed_email_domains' => ['acme.test']]);

    $this->post(route('sso.lookup'), ['email' => 'new.person@ACME.test'])->assertRedirect(route('sso.redirect', $this->organization));

    $this->from(route('sso.create'))->post(route('sso.lookup'), ['email' => 'someone@elsewhere.test'])
        ->assertRedirect(route('sso.create'))
        ->assertSessionHasErrors('email');
});

test('the login page offers single sign-on', function () {
    $this->get(route('login'))->assertOk()->assertSee('Company single sign-on (SSO)');
    $this->get(route('sso.create'))->assertOk()->assertSee('Work email');
});

test('administrators can connect an identity provider after its settings are checked', function () {
    SsoConnection::query()->delete();
    $issuer = 'https://login.acme.test/realms/staff';
    fakeIdentityProvider(issuer: $issuer);

    $this->actingAs(User::factory()->admin()->create())
        ->put(route('organization.sso.update'), ['issuer' => "{$issuer}/", 'client_id' => 'workdesk-app', 'client_secret' => 's3cret', 'label' => 'Acme account', 'is_enabled' => '1'])
        ->assertRedirect(route('organization.sso.edit'))
        ->assertSessionHas('status', 'Single sign-on is on. People can now sign in with Acme account.');

    $connection = SsoConnection::sole();
    expect($connection)->issuer->toBe($issuer)->client_secret->toBe('s3cret')->is_enabled->toBeTrue()
        ->and($connection->getRawOriginal('client_secret'))->not->toBe('s3cret');
});

test('the saved client secret is kept when the field is left empty', function () {
    fakeIdentityProvider();
    $secret = SsoConnection::sole()->client_secret;

    $this->actingAs(User::factory()->admin()->create())
        ->put(route('organization.sso.update'), ['issuer' => Issuer, 'client_id' => 'workdesk', 'client_secret' => '', 'is_enabled' => '0'])
        ->assertSessionHasNoErrors();

    expect(SsoConnection::sole())->client_secret->toBe($secret)->is_enabled->toBeFalse();
});

test('identity provider settings that cannot be verified are rejected', function (string $issuer, string $message) {
    Http::fake(['https://sso.wrong.test/*' => Http::response(['issuer' => 'https://someone-else.test'])]);

    $this->actingAs(User::factory()->admin()->create())
        ->put(route('organization.sso.update'), ['issuer' => $issuer, 'client_id' => 'workdesk', 'client_secret' => 'x'])
        ->assertSessionHasErrors(['issuer' => $message]);
})->with([
    'issuer mismatch' => ['https://sso.wrong.test/realms/acme', 'The identity provider says its issuer is https://someone-else.test, not https://sso.wrong.test/realms/acme.'],
    'private address' => ['https://127.0.0.1/realms/acme', 'The identity provider must be reachable on the public internet.'],
    'plain http' => ['http://sso.acme.test/realms/acme', 'Identity provider addresses must start with https://.'],
]);

test('private network identity providers can be allowed for self-hosted installations', function () {
    config(['helpdesk.sso.allow_private_network' => true]);
    fakeIdentityProvider(issuer: 'http://10.0.0.5:8080/realms/acme');

    $this->actingAs(User::factory()->admin()->create())
        ->put(route('organization.sso.update'), ['issuer' => 'http://10.0.0.5:8080/realms/acme', 'client_id' => 'workdesk', 'client_secret' => 'x'])
        ->assertSessionHasNoErrors();
});

test('only administrators on a plan with sso can manage it', function () {
    $this->actingAs(User::factory()->agent()->create())->get(route('organization.sso.edit'))->assertForbidden();

    $admin = User::factory()->admin()->create();
    $this->actingAs($admin)->get(route('organization.sso.edit'))->assertOk()->assertSee(route('sso.callback'));

    $this->organization->forceFill(['plan' => Plan::Business])->save();
    $this->actingAs($admin->fresh())->get(route('organization.sso.edit'))->assertForbidden();
});
