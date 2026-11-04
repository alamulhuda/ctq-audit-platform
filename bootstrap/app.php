<?php

use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        // Di belakang tunnel/proxy (cloudflared, load balancer), skema HTTPS asli
        // datang lewat header X-Forwarded-Proto. Tanpa ini URL aset & redirect
        // akan memakai http:// sehingga diblokir browser sebagai mixed content.
        $middleware->trustProxies(at: env('TRUSTED_PROXIES', '*'));

        // User yang sudah login lalu membuka /login diarahkan sesuai role-nya.
        $middleware->redirectUsersTo(function (): string {
            $user = auth()->user();

            return $user
                ? route($user->homeRouteName(), absolute: false)
                : '/';
        });
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
