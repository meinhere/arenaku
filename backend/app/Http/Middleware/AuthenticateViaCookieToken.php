<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Api\AuthController;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menerjemahkan token Sanctum dari cookie httpOnly menjadi header Authorization,
 * sehingga JavaScript tidak pernah memegang token (aman dari pencurian via XSS).
 *
 * Perlindungan CSRF untuk request yang terautentikasi via cookie:
 * request mutasi (POST/PUT/PATCH/DELETE) wajib membawa header kustom
 * X-Requested-With: XMLHttpRequest. Form lintas-situs tidak bisa menyetel header
 * kustom tanpa preflight CORS, dan origin asing ditolak CORS — jadi CSRF klasik
 * tidak bisa menembus. Cookie juga SameSite=Lax sebagai lapis kedua.
 * Request dengan header Authorization eksplisit (klien non-browser) tidak
 * dikenai syarat header ini karena tidak rentan CSRF.
 */
class AuthenticateViaCookieToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $fromCookie = false;
        if (! $request->headers->has('Authorization')) {
            $token = $request->cookie(AuthController::COOKIE_NAME);
            if (is_string($token) && $token !== '') {
                $request->headers->set('Authorization', 'Bearer '.$token);
                $fromCookie = true;
            }
        }

        // Login dikecualikan: cookie lama boleh ikut terkirim saat masuk ulang,
        // dan login sendiri dilindungi lockout + SameSite=Lax.
        $isLogin = $request->is('api/admin/login');
        if ($fromCookie && ! $isLogin && ! $request->isMethodSafe()
            && $request->header('X-Requested-With') !== 'XMLHttpRequest') {
            return response()->json([
                'message' => 'Permintaan ditolak: header keamanan tidak ditemukan. Muat ulang halaman lalu coba lagi.',
            ], 403);
        }

        return $next($request);
    }
}
