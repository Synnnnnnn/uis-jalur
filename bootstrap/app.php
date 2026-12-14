<?php

use App\Http\Middleware\UseDemoDatabase;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // In production the app sits behind Caddy on a private Docker network. Trusting
        // private-range proxies lets Laravel see HTTPS (secure cookies, https:// URLs) and the
        // real client IP (login throttling, audit log). Public addresses are never trusted, so
        // a client cannot fake X-Forwarded-For. No effect locally (Herd sends no such headers).
        // Demo mode (local only): run every web request on the mock database.
        $middleware->web(prepend: [UseDemoDatabase::class]);

        $middleware->trustProxies(at: ['10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', '127.0.0.1']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // 404: a page that does not exist sends people home (their dashboard, the admin panel or
        // the login page). Files, JSON and form posts keep a plain 404.
        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            $isPage = $request->isMethod('GET')
                && ! $request->expectsJson()
                && ! $request->is('api/*', 'simulation/*', 'livewire*/*')
                && ! preg_match('/\.[A-Za-z0-9]{1,8}$/', $request->path());

            return $isPage
                ? redirect()->route('home')->with('status', 'Halaman tidak dijumpai (404).')
                : null;
        });
    })->create();
