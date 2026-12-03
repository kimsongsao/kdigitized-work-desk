<x-layouts.guest :title="__('Log in')">
    <h1 class="auth-title mb-4">{{ __('Welcome back') }}</h1>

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
            <div class="input-group input-group-flat">
                <span class="input-group-text"><i class="ti ti-mail"></i></span>
                <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="username" @class(['form-control', 'is-invalid' => $errors->has('email')]) placeholder="you@company.com">
            </div>
            <x-field-error name="email" />
        </div>

        <div class="mb-3">
            <label class="form-label" for="password">{{ __('Password') }}</label>
            <x-password-input placeholder="••••••••" />
            <x-field-error name="password" />
        </div>

        <label class="form-check mb-3">
            <input type="checkbox" name="remember" class="form-check-input">
            <span class="form-check-label">{{ __('Remember me on this device') }}</span>
        </label>

        <button type="submit" class="btn btn-primary w-100">{{ __('Log in') }}</button>
    </form>

    <div class="text-center mt-3">
        <a href="{{ route('sso.create') }}" class="link-secondary small">
            <i class="ti ti-building me-1"></i>{{ __('Company single sign-on (SSO)') }}
        </a>
    </div>

    @if (App\Enums\SocialProvider::enabled() !== [])
        <div class="hr-text my-4 text-secondary">{{ __('or') }}</div>
        <x-social-login :divider="false" />
    @endif

    <x-slot:footer>
        <p class="text-center text-secondary small mt-5 mb-0">
            {{ __('New to :app?', ['app' => config('app.name')]) }}
            <a href="{{ route('register') }}">{{ __('Create a workspace for your company') }}</a>
        </p>
    </x-slot:footer>
</x-layouts.guest>
