<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {

        // Cloudflare (Layer 1): the visitor's real address and https come from Cloudflare's own addresses only.
        $middleware->trustProxies(
            at: \App\Support\Cloudflare::IP_RANGES,
            headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO,
        );

        // Opt-in canonical-host redirect (SEO). A no-op until the owner enables it in admin.
        $middleware->web(prepend: [\App\Http\Middleware\RedirectToCanonicalHost::class]);

        // Two distinct audiences now share this application: staff on
        // /admin/* (session login at admin.login) and customers on the
        // Phase B customer web app (OTP session login at customer.login).
        // Previously this unconditionally sent EVERY unauthenticated guest
        // to the admin login screen — correct while /admin was the only
        // authenticated surface, but it would drop a customer who followed
        // a link to their own account onto a staff email/password form.
        // Admin behaviour is unchanged; only non-admin paths are affected.
        $middleware->redirectGuestsTo(function (Request $request) {
            if ($request->is('admin', 'admin/*')) {
                return route('admin.login');
            }

            if ($request->is('provider', 'provider/*')) {
                return route('provider.login');
            }

            if ($request->is('seller', 'seller/*')) {
                return route('seller.login');
            }

            // Owner 2026-11-09: the Rider app opens /rider; signed out, it must show the rider sign-in, not the customer one.
            if ($request->is('rider', 'rider/*')) {
                return route('rider.login');
            }

            // Field associates bookmark their page: after signing in they land back on it.
            if ($request->is('account/field-work')) {
                return route('customer.login', ['intended' => '/account/field-work']);
            }

            return route('customer.login');
        });

        // Mission Phase 16 -- see AppServiceProvider::boot()'s docblock for
        // the finding this closes. Applies Laravel's standard throttle:api
        // middleware (using the 'api' limiter registered there) to every
        // route in routes/api.php.
        $middleware->throttleApi();

        // Ready-made public pages for visitors who have not signed in (App\Http\Middleware\CachePublicPage).
        $middleware->alias(['page.cache' => \App\Http\Middleware\CachePublicPage::class]);

        // F1 — first-touch UTM / click-id capture on web pages.
        $middleware->web(append: [\App\Http\Middleware\CaptureAcquisition::class]);

        // Customer pages in English or Telugu (Admin → Website text & language); staff panels stay English.
        $middleware->web(append: [\App\Http\Middleware\SetCustomerLocale::class]);

        // Inside the Rider app, Partner app pages say "open the Partner app" (and the other way round).
        $middleware->web(append: [\App\Http\Middleware\OpenInRightApp::class]);

        // Last-active time for the admin Online column (writes after the response, at most once a minute).
        $middleware->web(append: [\App\Http\Middleware\TouchLastSeen::class]);
        $middleware->api(append: [\App\Http\Middleware\TouchLastSeen::class]);

        // Admin-controlled security headers (Admin → System → Security headers). Global so /api/* gets nosniff too.
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);

        // Security (owner 2026-11-29): live site always on https (http -> 301 https). First, before any session work.
        $middleware->prepend(\App\Http\Middleware\ForceHttps::class);

    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // api/* is stateless JSON. The Phase 2 push-token endpoints
        // (push/*, admin/push/*) are session-guarded but are only ever
        // called by fetch() from the web apps — they must answer 401/422
        // as JSON too, not redirect to a login page.
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*', 'push/*', 'admin/push/*'),
        );
    })->create();