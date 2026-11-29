<?php

namespace App\Actions\Auth;

use App\Exceptions\SocialLoginException;
use App\Models\Organization;
use App\Models\SocialAccount;
use App\Models\SsoConnection;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Socialite\Contracts\User as IdentityProviderUser;

class LoginWithSso
{
    /**
     * Find or create the user for someone signed in by their company's identity provider.
     *
     * The identity provider is configured by the company's own administrator, so the emails it vouches for
     * are trusted inside that company only. An identity seen before signs in as its user; otherwise the
     * account with the same email in the company is linked, and anyone new gets an account with the
     * company's default role.
     *
     * @throws SocialLoginException
     */
    public function handle(Organization $organization, IdentityProviderUser $identity): User
    {
        $user = DB::transaction(function () use ($organization, $identity): User {
            $providerId = $organization->id.':'.$identity->getId();

            $account = SocialAccount::query()
                ->where('provider', SsoConnection::Provider)
                ->where('provider_id', $providerId)
                ->first();

            $user = $account?->user()->withoutGlobalScope('organization')->first() ?? $this->findOrCreateUser($organization, $identity);

            $account ??= $user->socialAccounts()->make(['provider' => SsoConnection::Provider, 'provider_id' => $providerId]);
            $account->fill(['avatar_url' => $identity->getAvatar(), 'last_login_at' => now()])->save();

            return $user;
        });

        if ($user->organization_id !== $organization->id) {
            throw new SocialLoginException(__('This email address belongs to another WorkDesk workspace.'));
        }

        if (! $user->is_active) {
            throw new SocialLoginException(__('Your account has been deactivated.'));
        }

        return $user;
    }

    /**
     * @throws SocialLoginException
     */
    private function findOrCreateUser(Organization $organization, IdentityProviderUser $identity): User
    {
        $email = Str::lower(trim((string) $identity->getEmail()));

        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new SocialLoginException(__('Your identity provider did not share an email address. Ask your administrator to release the email claim to WorkDesk.'));
        }

        $existing = User::withoutGlobalScope('organization')->where('email', $email)->first();

        if ($existing !== null) {
            if ($existing->organization_id !== $organization->id) {
                throw new SocialLoginException(__('This email address belongs to another WorkDesk workspace.'));
            }

            if ($existing->socialAccounts()->where('provider', SsoConnection::Provider)->exists()) {
                throw new SocialLoginException(__('Your account is already linked to a different single sign-on identity. Ask your administrator for help.'));
            }

            return $existing;
        }

        $user = new User([
            'name' => Str::limit((string) ($identity->getName() ?: $email), 255, ''),
            'email' => $email,
        ]);
        $user->organization()->associate($organization);
        $user->email_verified_at = now();
        $user->locale = app()->getLocale();
        $user->save();

        return $user;
    }
}
