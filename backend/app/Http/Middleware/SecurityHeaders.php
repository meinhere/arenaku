<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Header keamanan untuk semua respons API.
 * HSTS hanya dikirim saat request HTTPS (mengirimnya lewat HTTP tidak berguna
 * dan bisa mengunci domain lokal saat pengembangan).
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'");
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        if ($request->secure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        // Respons admin berisi data pelanggan: jangan disimpan cache perantara/browser.
        if ($request->is('api/admin/*')) {
            $response->headers->set('Cache-Control', 'no-store');
        }

        return $response;
    }
}
