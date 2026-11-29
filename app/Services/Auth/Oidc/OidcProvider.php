<?php

namespace App\Services\Auth\Oidc;

use Illuminate\Support\Facades\Http;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\User;

/**
 * A Socialite provider for any OpenID Connect identity provider, configured from its discovery document.
 *
 * Uses the authorization code flow with PKCE. The code is exchanged for tokens server to server with
 * the client secret in the request body (client_secret_post), and the person's details are read from
 * the provider's userinfo endpoint.
 */
class OidcProvider extends AbstractProvider
{
    /**
     * @var list<string>
     */
    protected $scopes = ['openid', 'email', 'profile'];

    protected $scopeSeparator = ' ';

    protected $usesPKCE = true;

    /**
     * @var array{issuer: string, authorization_endpoint: string, token_endpoint: string, userinfo_endpoint: string}
     */
    private array $endpoints;

    /**
     * Point the provider at the identity provider's endpoints.
     *
     * @param  array{issuer: string, authorization_endpoint: string, token_endpoint: string, userinfo_endpoint: string}  $endpoints
     */
    public function withEndpoints(array $endpoints): static
    {
        $this->endpoints = $endpoints;

        return $this;
    }

    protected function getAuthUrl($state): string
    {
        return $this->buildAuthUrlFromBase($this->endpoints['authorization_endpoint'], $state);
    }

    protected function getTokenUrl(): string
    {
        return $this->endpoints['token_endpoint'];
    }

    /**
     * Exchange the authorization code for tokens.
     *
     * @param  string  $code
     * @return array<string, mixed>
     *
     * @throws OidcException
     */
    public function getAccessTokenResponse($code): array
    {
        $response = Http::asForm()
            ->acceptJson()
            ->timeout(config('helpdesk.sso.timeout_seconds'))
            ->withoutRedirecting()
            ->post($this->getTokenUrl(), $this->getTokenFields($code));

        if (! $response->successful() || ! is_string($response->json('access_token'))) {
            throw new OidcException('The identity provider did not return an access token.');
        }

        return $response->json();
    }

    /**
     * Read the signed-in person's claims from the userinfo endpoint.
     *
     * @param  string  $token
     * @return array<string, mixed>
     *
     * @throws OidcException
     */
    protected function getUserByToken($token): array
    {
        $response = Http::withToken($token)
            ->acceptJson()
            ->timeout(config('helpdesk.sso.timeout_seconds'))
            ->withoutRedirecting()
            ->get($this->endpoints['userinfo_endpoint']);

        if (! $response->successful() || ! is_array($response->json()) || blank($response->json('sub'))) {
            throw new OidcException('The identity provider did not return the signed-in user.');
        }

        return $response->json();
    }

    /**
     * @param  array<string, mixed>  $user
     */
    protected function mapUserToObject(array $user): User
    {
        return (new User)->setRaw($user)->map([
            'id' => (string) $user['sub'],
            'nickname' => $user['preferred_username'] ?? null,
            'name' => $user['name'] ?? trim(($user['given_name'] ?? '').' '.($user['family_name'] ?? '')) ?: ($user['preferred_username'] ?? null),
            'email' => $user['email'] ?? null,
            'avatar' => $user['picture'] ?? null,
        ]);
    }
}
