<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Send pages opened over plain http to https.
 *
 * Session cookies are marked secure, and a browser drops a secure cookie set
 * over http. Anyone who reached the site by an http:// link therefore had no
 * session, and every form they sent (sign up, sign in) failed with 419.
 *
 * Only page loads are redirected. API calls and provider webhooks are left
 * alone: redirecting a POST would lose its body.
 */
class RedirectToHttps
{
    public function handle(Request $request, Closure $next): Response
    {
        if (app()->environment('production')
            && !$request->secure()
            && $request->isMethodSafe()
            && !$request->is('api/*', 'up')) {
            return redirect()->secure($request->getRequestUri(), 301);
        }

        return $next($request);
    }
}
