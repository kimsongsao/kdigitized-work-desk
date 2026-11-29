<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateSsoSettingsRequest;
use App\Models\SsoConnection;
use App\Services\Auth\Oidc\OidcDiscovery;
use App\Services\Auth\Oidc\OidcException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SsoSettingsController extends Controller
{
    /**
     * Show the company's single sign-on settings, with the values to register in the identity provider.
     */
    public function edit(Request $request): View
    {
        $organization = $request->user()->organization;

        return view('organization.sso', [
            'organization' => $organization,
            'connection' => $organization->ssoConnection ?? new SsoConnection(['is_enabled' => false]),
        ]);
    }

    /**
     * Save the identity provider after checking that its OpenID Connect settings can be read.
     *
     * @throws ValidationException
     */
    public function update(UpdateSsoSettingsRequest $request, OidcDiscovery $discovery): RedirectResponse
    {
        $organization = $request->user()->organization;
        $connection = $organization->ssoConnection ?? $organization->ssoConnection()->make();

        $connection->fill([
            ...$request->safe()->except('client_secret'),
            'is_enabled' => $request->boolean('is_enabled'),
        ]);
        if ($request->filled('client_secret')) {
            $connection->client_secret = $request->validated('client_secret');
        }

        try {
            $discovery->refresh($connection->normalizedIssuer());
        } catch (OidcException $exception) {
            throw ValidationException::withMessages(['issuer' => $exception->getMessage()]);
        }

        $connection->issuer = $connection->normalizedIssuer();
        $connection->save();

        return redirect()->route('organization.sso.edit')->with('status', $connection->is_enabled
            ? __('Single sign-on is on. People can now sign in with :provider.', ['provider' => $connection->buttonLabel()])
            : __('Single sign-on settings saved. Turn it on when you are ready.'));
    }
}
