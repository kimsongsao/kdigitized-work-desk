<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\LoginWithSso;
use App\Exceptions\SocialLoginException;
use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\SsoConnection;
use App\Models\User;
use App\Services\Auth\Oidc\OidcDiscovery;
use App\Services\Auth\Oidc\OidcProvider;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Laravel\Socialite\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;
use Throwable;

class SsoController extends Controller
{
    /**
     * Show the "sign in with your company account" form.
     */
    public function create(): View
    {
        return view('auth.sso');
    }

    /**
     * Find the company for a work email and send the person to its identity provider.
     *
     * A known email belongs to its company; otherwise the company that auto-accepts the email's domain is used.
     */
    public function lookup(Request $request): RedirectResponse
    {
        $email = Str::lower(trim((string) $request->validate(['email' => ['required', 'email', 'max:255']])['email']));

        $organization = User::withoutGlobalScope('organization')->where('email', $email)->first()?->organization
            ?? Organization::forEmailDomain($email);

        if ($organization?->activeSsoConnection() === null) {
            return back()->withInput()->withErrors(['email' => __('Single sign-on is not set up for this email address. Log in with your password instead.')]);
        }

        return redirect()->route('sso.redirect', $organization);
    }

    /**
     * Send the person to their company's identity provider. Companies can share this link directly.
     */
    public function redirect(Request $request, Organization $organization, OidcDiscovery $discovery): SymfonyRedirectResponse
    {
        $connection = $organization->activeSsoConnection();
        abort_if($connection === null, 404);

        try {
            $provider = $this->provider($connection, $discovery);
        } catch (Throwable $exception) {
            report($exception);

            return redirect()->route('login')->withErrors(['social' => __('Your company\'s identity provider could not be reached. Please try again later or contact your administrator.')]);
        }

        $request->session()->put('sso_organization_id', $organization->id);

        return $provider->redirect();
    }

    /**
     * Sign the person in when the identity provider sends them back.
     */
    public function callback(Request $request, OidcDiscovery $discovery, LoginWithSso $login): RedirectResponse
    {
        $organization = Organization::find($request->session()->pull('sso_organization_id'));
        $connection = $organization?->activeSsoConnection();

        if ($connection === null) {
            return redirect()->route('login')->withErrors(['social' => __('Single sign-on expired or is no longer available. Please start again.')]);
        }

        if ($request->filled('error')) {
            return redirect()->route('login')->withErrors(['social' => __('Sign in with :provider was cancelled or failed. Please try again.', ['provider' => $connection->buttonLabel()])]);
        }

        try {
            $user = $login->handle($organization, $this->provider($connection, $discovery)->user());
        } catch (SocialLoginException $exception) {
            return redirect()->route('login')->withErrors(['social' => $exception->getMessage()]);
        } catch (Throwable $exception) {
            report($exception);

            return redirect()->route('login')->withErrors(['social' => __('Sign in with :provider was cancelled or failed. Please try again.', ['provider' => $connection->buttonLabel()])]);
        }

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    private function provider(SsoConnection $connection, OidcDiscovery $discovery): OidcProvider
    {
        /** @var OidcProvider $provider */
        $provider = Socialite::buildProvider(OidcProvider::class, [
            'client_id' => $connection->client_id,
            'client_secret' => $connection->client_secret,
            'redirect' => route('sso.callback'),
        ]);

        return $provider->withEndpoints($discovery->endpoints($connection->normalizedIssuer()));
    }
}
