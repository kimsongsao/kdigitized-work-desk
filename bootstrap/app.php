<?php

use App\Http\Middleware\EnsurePlanFeature;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\IdentifyOrganization;
use App\Http\Middleware\SetLocale;
use App\Support\TrustedProxies;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Behind Cloudflare, a load balancer or a reverse proxy, trust its X-Forwarded-* headers so links use
        // https and the visitor's real IP is known. Read from the environment because configuration is not
        // loaded yet at this point.
        if (($proxies = TrustedProxies::parse(env('TRUSTED_PROXIES'))) !== null) {
            $middleware->trustProxies(at: $proxies);
        }

        $middleware->web(append: [SetLocale::class]);
        $middleware->api(append: [SetLocale::class]);

        $middleware->alias([
            'active' => EnsureUserIsActive::class,
            'tenant' => IdentifyOrganization::class,
            'feature' => EnsurePlanFeature::class,
        ]);

        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: IdentifyOrganization::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
