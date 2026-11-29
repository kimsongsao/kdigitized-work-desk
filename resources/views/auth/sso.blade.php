<x-layouts.guest :title="__('Single sign-on')">
    <h1 class="h1 mb-1">{{ __('Sign in with your company account') }}</h1>
    <p class="text-secondary mb-4">{{ __('Enter your work email and we will send you to your company\'s sign-in page.') }}</p>

    <form method="POST" action="{{ route('sso.lookup') }}" novalidate>
        @csrf

        <div class="mb-4">
            <label class="form-label" for="email">{{ __('Work email') }}</label>
            <div class="input-group input-group-flat">
                <span class="input-group-text"><i class="ti ti-building"></i></span>
                <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="username" @class(['form-control', 'is-invalid' => $errors->has('email')]) placeholder="you@company.com">
            </div>
            <x-field-error name="email" />
        </div>

        <button type="submit" class="btn btn-primary btn-lg w-100">{{ __('Continue') }} <i class="ti ti-arrow-right icon ms-1"></i></button>
    </form>

    <x-slot:footer>
        <div class="text-center text-secondary mt-4">
            <a href="{{ route('login') }}" class="fw-medium"><i class="ti ti-arrow-left"></i> {{ __('Log in with email and password') }}</a>
        </div>
    </x-slot:footer>
</x-layouts.guest>
