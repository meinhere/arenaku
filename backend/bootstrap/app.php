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
        // Di belakang proxy PaaS (Render) dan rewrite Vercel, IP klien dan
        // skema HTTPS datang lewat X-Forwarded-*. Tanpa ini rate limiting
        // per-IP dan deteksi HTTPS salah baca. Aman di PaaS karena hanya
        // load balancer platform yang bisa menjangkau aplikasi.
        $middleware->trustProxies(at: '*');
        // Token admin dari cookie httpOnly diterjemahkan sebelum auth:sanctum berjalan;
        // header keamanan diterapkan ke seluruh respons API.
        $middleware->api(prepend: [
            \App\Http\Middleware\AuthenticateViaCookieToken::class,
        ]);
        $middleware->api(append: [
            \App\Http\Middleware\SecurityHeaders::class,
        ]);
        // API tidak punya halaman login: tamu menerima 401 JSON, bukan redirect
        // (tanpa ini, request tanpa Accept: application/json melempar 500).
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('api/*') ? null : '/');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        // Database terkunci setelah retry: 503 jujur, bukan 500 mentah.
        $exceptions->render(function (\App\Exceptions\DatabaseBusyException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], 503)
                    ->header('Retry-After', '2');
            }
        });
    })->create();
