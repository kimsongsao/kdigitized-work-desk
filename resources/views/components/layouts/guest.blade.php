@props(['title' => null])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">

        <title>{{ $title ? "{$title} · " : '' }}{{ __(config('app.name')) }}</title>

        <x-favicon />
        <x-theme-script />
        @fonts
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body>
        <div class="row g-0 min-vh-100">
            <div class="col-12 col-lg-6 col-xl-5 d-flex flex-column auth-form-side">
                <div class="auth-mobile-glow d-lg-none" aria-hidden="true"></div>
                <div class="d-flex align-items-center justify-content-between px-4 px-sm-5 pt-4">
                    <a href="{{ route('login') }}" class="d-flex align-items-center gap-2 text-reset text-decoration-none fw-bold">
                        <span class="avatar avatar-sm bg-primary text-white"><i class="ti ti-headset fs-2"></i></span>
                        {{ __(config('app.name')) }}
                    </a>
                    <div class="d-flex align-items-center">
                        <x-language-switcher />
                        <button type="button" class="nav-link px-2" data-theme-toggle title="{{ __('Switch light / dark mode') }}" aria-label="{{ __('Switch light / dark mode') }}">
                            <i class="ti ti-moon fs-2 hide-theme-dark"></i>
                            <i class="ti ti-sun fs-2 hide-theme-light"></i>
                        </button>
                    </div>
                </div>

                <div class="flex-fill d-flex align-items-center">
                    <div class="container container-tight py-5 px-4 px-sm-5">
                        {{ $slot }}
                        {{ $footer ?? '' }}
                    </div>
                </div>

                <x-copyright class="d-block text-center text-secondary small pb-4 px-4" />
            </div>

            <div class="col-lg-6 col-xl-7 d-none d-lg-flex auth-cover">
                <div class="auth-cover-content">
                    <span class="badge auth-cover-badge mb-4"><i class="ti ti-sparkles me-1"></i> {{ __('Support and projects, together') }}</span>
                    <h1 class="auth-cover-title text-white mb-3">{{ __('Resolve requests and deliver projects in one place.') }}</h1>
                    <p class="text-white opacity-75 fs-3 mb-4">{{ __('Help desk, SLAs, task boards and reports for teams of every size.') }}</p>

                    <div class="row g-2 mb-5">
                        @foreach ([
                            ['ti-ticket', __('Tickets & SLAs'), __('Track every request to resolution')],
                            ['ti-layout-kanban', __('Boards & burndown'), __('Plan work and see it burn down')],
                            ['ti-microphone', __('Voice & files'), __('Type, talk or attach screenshots')],
                            ['ti-shield-lock', __('SSO & Khmer'), __('Company sign-in, in two languages')],
                        ] as [$icon, $feature, $detail])
                            <div class="col-6">
                                <div class="auth-feature">
                                    <span class="auth-feature-icon"><i class="ti {{ $icon }}"></i></span>
                                    <div>
                                        <div class="fw-medium text-white">{{ $feature }}</div>
                                        <div class="small text-white opacity-75">{{ $detail }}</div>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <div class="auth-previews" aria-hidden="true">
                        <div class="card auth-preview auth-preview-ticket shadow-lg">
                            <div class="card-body">
                                <div class="d-flex align-items-center gap-2 mb-2">
                                    <span class="badge bg-green-lt">{{ __('Resolved') }}</span>
                                    <span class="text-secondary small">HD-01024</span>
                                </div>
                                <div class="fw-medium mb-2">{{ __('Question about my latest invoice') }}</div>
                                <div class="d-flex align-items-center gap-2 text-secondary small">
                                    <span class="avatar avatar-xs bg-blue-lt">AS</span>
                                    {{ __('Fixed in 42 minutes') }}
                                    <i class="ti ti-circle-check-filled text-green ms-auto fs-2"></i>
                                </div>
                            </div>
                        </div>
                        <div class="card auth-preview auth-preview-chart shadow-lg">
                            <div class="card-body">
                                <div class="d-flex align-items-center mb-2">
                                    <span class="fw-medium small">{{ __('Burndown') }}</span>
                                    <span class="badge bg-green-lt ms-auto"><i class="ti ti-trending-up"></i> {{ __('On track') }}</span>
                                </div>
                                <svg viewBox="0 0 200 70" class="w-100" role="presentation">
                                    <line x1="4" y1="8" x2="196" y2="64" stroke="#9ba9be" stroke-width="2" stroke-dasharray="5 4" />
                                    <path d="M4 8 L36 12 L64 22 L92 26 L120 38 L148 46" fill="none" stroke="#066fd1" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round" />
                                    <path d="M4 8 L36 12 L64 22 L92 26 L120 38 L148 46 L148 66 L4 66 Z" fill="#066fd1" opacity="0.12" />
                                    <circle cx="148" cy="46" r="4" fill="#066fd1" />
                                </svg>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex flex-wrap column-gap-4 row-gap-1 mt-4 small text-white opacity-75">
                        <span><i class="ti ti-lock me-1"></i> {{ __('Each company\'s data is kept separate') }}</span>
                        <span><i class="ti ti-key me-1"></i> {{ __('Sign in with your company account') }}</span>
                    </div>
                </div>
            </div>
        </div>

        @stack('scripts')
    </body>
</html>
