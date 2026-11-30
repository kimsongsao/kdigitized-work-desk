<x-layouts.guest :title="__('Log in')">
    <div class="mb-4">
        <h1 class="auth-title mb-2">{{ __('Welcome back') }}</h1>
        <p class="text-secondary mb-0">{{ __('Sign in to your workspace to follow requests, tickets and projects.') }}</p>
    </div>

    @if (session('status'))
        <div class="alert alert-success" role="status"><i class="ti ti-circle-check me-1"></i> {{ session('status') }}</div>
    @endif

    @error('social')
        <div class="alert alert-danger" role="alert"><i class="ti ti-alert-circle me-1"></i> {{ $message }}</div>
    @enderror

    <form method="POST" action="{{ route('login') }}" novalidate>
        @csrf

        <div class="mb-3">
            <label class="form-label" for="email">{{ __('Email address') }}</label>
            <div class="input-group input-group-flat auth-input">
                <span class="input-group-text"><i class="ti ti-mail"></i></span>
                <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="username" @class(['form-control', 'is-invalid' => $errors->has('email')]) placeholder="you@company.com">
            </div>
            <x-field-error name="email" />
        </div>

        <div class="mb-3">
            <label class="form-label" for="password">{{ __('Password') }}</label>
            <div class="auth-input">
                <x-password-input />
            </div>
            <x-field-error name="password" />
        </div>

        <label class="form-check mb-4">
            <input type="checkbox" name="remember" class="form-check-input">
            <span class="form-check-label">{{ __('Remember me on this device') }}</span>
        </label>

        <button type="submit" class="btn btn-primary btn-lg w-100 auth-submit">{{ __('Log in') }} <i class="ti ti-arrow-right icon ms-1"></i></button>
    </form>

    <div class="hr-text my-4 text-secondary">{{ __('or continue with') }}</div>

    <div class="d-grid gap-2">
        <a href="{{ route('sso.create') }}" class="btn btn-social w-100">
            <i class="ti ti-building-skyscraper fs-2 text-primary"></i> {{ __('Company single sign-on (SSO)') }}
        </a>
        <x-social-login :divider="false" />
    </div>

    <x-slot:footer>
        <div class="auth-footer-card mt-4">
            <span class="avatar avatar-sm bg-primary-lt"><i class="ti ti-building-plus"></i></span>
            <div class="flex-fill small">
                <div class="fw-medium">{{ __('New to :app?', ['app' => config('app.name')]) }}</div>
                <a href="{{ route('register') }}">{{ __('Create a workspace for your company') }} <i class="ti ti-arrow-right"></i></a>
            </div>
        </div>
    </x-slot:footer>
</x-layouts.guest>
