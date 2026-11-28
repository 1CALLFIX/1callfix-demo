<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Security (owner 2026-11-29): on the live site every page is served over https. A visitor who types
 * http://1callfix.com/login (or follows an old http link) is sent to the same address on https with a permanent
 * redirect, the query string kept, so a password is never typed on an unencrypted page (public Wi-Fi).
 *
 * Only in production and only when APP_URL is https, so local development (http://127.0.0.1) and the tests are
 * untouched. Behind Cloudflare the https check uses X-Forwarded-Proto from its trusted IP ranges (bootstrap/app.php).
 * GET and HEAD are redirected; anything else gets 403 rather than being silently re-sent without its body.
 */
class ForceHttps
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->secure() || ! self::active()) {
            return $next($request);
        }

        if (! in_array($request->getMethod(), ['GET', 'HEAD'], true)) {
            abort(403, 'Please use the secure https address.');
        }

        return redirect()->to('https://'.$request->getHttpHost().$request->getRequestUri(), 301);
    }

    public static function active(): bool
    {
        return app()->environment('production') && str_starts_with((string) config('app.url'), 'https://');
    }
}
