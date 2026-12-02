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
        // The app sits behind Cloudflare, which terminates TLS and forwards
        // plain HTTP. Without this every generated link (docs, payer pages,
        // signed URLs) said http://. Only the protocol header is trusted, so
        // a client cannot spoof its IP for rate limits or allow-lists.
        $middleware->trustProxies(at: '*', headers: Request::HEADER_X_FORWARDED_PROTO);

        $middleware->web(prepend: [\App\Http\Middleware\RedirectToHttps::class]);

        $middleware->alias([
            'auth.api-key' => \App\Http\Middleware\AuthenticateApiKey::class,
            'backend.auth' => \App\Http\Middleware\BackendAuth::class,
            'merchant.auth' => \App\Http\Middleware\MerchantAuth::class,
            'admin.auth' => \App\Http\Middleware\AdminAuth::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // An expired form (left open past the session lifetime, or across a
        // deploy) used to show a bare "419 Page Expired". Send the person back
        // to the form with what they typed and a sentence saying what to do.
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\HttpException $e, Request $request) {
            if ($e->getStatusCode() !== 419 || $request->expectsJson()) {
                return null;
            }

            return redirect()->back()
                ->withInput($request->except(['password', 'password_confirmation', 'current_password', '_token']))
                ->withErrors(['session' => 'Your session expired before the form was sent. Please try again.']);
        });
    })->create();
