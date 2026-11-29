@php
    $callbackUrl = route('sso.callback');
    $signInUrl = route('sso.redirect', $organization);
@endphp

<x-layouts.app :title="__('Single sign-on')">
    <x-slot:header>
        <x-page-header :pretitle="__('Organization settings')" :title="__('Single sign-on')">
            <div class="text-secondary mt-1">{{ __('Let people sign in with your company\'s identity provider, such as Keycloak, Microsoft Entra ID, Okta or your own IAM, using OpenID Connect.') }}</div>
        </x-page-header>
    </x-slot:header>

    <div class="row row-cards">
        <div class="col-lg-7">
            <form method="POST" action="{{ route('organization.sso.update') }}" class="card">
                @csrf
                @method('PUT')
                <div class="card-header">
                    <h3 class="card-title">{{ __('Identity provider') }}</h3>
                    <div class="card-actions">
                        @if ($connection->exists && $connection->is_enabled)
                            <span class="badge bg-green-lt"><i class="ti ti-circle-check"></i> {{ __('On') }}</span>
                        @else
                            <span class="badge bg-secondary-lt">{{ __('Off') }}</span>
                        @endif
                    </div>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label required" for="issuer">{{ __('Issuer URL') }}</label>
                        <input id="issuer" name="issuer" type="url" value="{{ old('issuer', $connection->issuer) }}" required maxlength="2048" placeholder="https://sso.example.com/realms/your-realm" @class(['form-control', 'is-invalid' => $errors->has('issuer')])>
                        <div class="form-hint">{{ __('For Keycloak this is the realm URL, for example https://sso.example.com/realms/your-realm. WorkDesk reads the rest from its /.well-known/openid-configuration.') }}</div>
                        <x-field-error name="issuer" />
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label required" for="client_id">{{ __('Client ID') }}</label>
                            <input id="client_id" name="client_id" type="text" value="{{ old('client_id', $connection->client_id) }}" required maxlength="255" autocomplete="off" @class(['form-control', 'is-invalid' => $errors->has('client_id')])>
                            <x-field-error name="client_id" />
                        </div>
                        <div class="col-md-6">
                            <label @class(['form-label', 'required' => ! $connection->exists]) for="client_secret">{{ __('Client secret') }}</label>
                            <input id="client_secret" name="client_secret" type="password" maxlength="2048" autocomplete="new-password" placeholder="{{ $connection->exists ? __('Saved — leave empty to keep it') : '' }}" @class(['form-control', 'is-invalid' => $errors->has('client_secret')])>
                            <x-field-error name="client_secret" />
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="label">{{ __('Button text') }} <span class="form-label-description">{{ __('Optional') }}</span></label>
                        <input id="label" name="label" type="text" value="{{ old('label', $connection->label) }}" maxlength="60" placeholder="{{ __('Single sign-on') }}" class="form-control">
                        <div class="form-hint">{{ __('Shown to your people, for example "Acme account".') }}</div>
                    </div>
                    <label class="form-check form-switch mb-0">
                        <input type="hidden" name="is_enabled" value="0">
                        <input type="checkbox" name="is_enabled" value="1" class="form-check-input" @checked(old('is_enabled', $connection->is_enabled))>
                        <span class="form-check-label">{{ __('Allow people to sign in with single sign-on') }}</span>
                    </label>
                    <div class="form-hint">{{ __('People who sign in for the first time get an account with your default role. Password sign-in keeps working.') }}</div>
                </div>
                <div class="card-footer d-flex">
                    <a href="{{ route('organization.edit') }}" class="btn btn-link">{{ __('Back') }}</a>
                    <button type="submit" class="btn btn-primary ms-auto"><i class="ti ti-plug-connected icon"></i> {{ __('Check and save') }}</button>
                </div>
            </form>
        </div>

        <div class="col-lg-5">
            <div class="card">
                <div class="card-header"><h3 class="card-title">{{ __('Set up the client in your identity provider') }}</h3></div>
                <div class="card-body">
                    <ol class="ps-3 mb-3">
                        <li>{{ __('Create an OpenID Connect client with client authentication (a confidential client) and the standard authorization code flow.') }}</li>
                        <li>{{ __('Add this redirect URI:') }}</li>
                    </ol>
                    <div class="input-group mb-3">
                        <input type="text" class="form-control font-monospace" value="{{ $callbackUrl }}" readonly aria-label="{{ __('Redirect URI') }}">
                    </div>
                    <ol class="ps-3 mb-0" start="3">
                        <li>{{ __('Make sure the email and profile scopes are released, then copy the client ID and secret here.') }}</li>
                    </ol>
                </div>
                <div class="card-body border-top">
                    <div class="subheader mb-2">{{ __('Direct sign-in link') }}</div>
                    <div class="input-group">
                        <input type="text" class="form-control font-monospace" value="{{ $signInUrl }}" readonly aria-label="{{ __('Direct sign-in link') }}">
                    </div>
                    <div class="form-hint">{{ __('Share it on your intranet, or add it as an app tile in your identity provider. People can also choose "Sign in with SSO" on the login page and enter their work email.') }}</div>
                </div>
            </div>
        </div>
    </div>
</x-layouts.app>
