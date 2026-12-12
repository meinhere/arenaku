<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use App\Models\AuditLog;
use App\Models\User;

/**
 * Autentikasi admin.
 *
 * Token Sanctum tidak pernah dikirim ke JavaScript: token disimpan di cookie
 * httpOnly + SameSite=Lax (lihat middleware AuthenticateViaCookieToken yang
 * menerjemahkannya menjadi header Authorization). Token berumur pendek
 * (SANCTUM_EXPIRATION_MINUTES, default 720 = 12 jam) dan dicabut semua saat logout.
 *
 * Login dilindungi lockout: 5 kegagalan per menit per email+IP -> 429.
 */
class AuthController extends Controller
{
    public const COOKIE_NAME = 'arenaku_token';
    private const MAX_LOGIN_ATTEMPTS = 5;
    private const LOGIN_DECAY_SECONDS = 60;

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required','email'], 'password' => ['required','string']]);
        $throttleKey = Str::lower($data['email']).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_LOGIN_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            return response()->json([
                'message' => "Terlalu banyak percobaan masuk. Coba lagi dalam {$seconds} detik.",
                'retry_after' => $seconds,
            ], 429)->header('Retry-After', (string) $seconds);
        }

        $user = User::where('email', $data['email'])->first();
        // Hash dummy: bcrypt tetap dijalankan walau email tidak terdaftar,
        // supaya waktu respons tidak membocorkan email mana yang terdaftar.
        // Hash::check dihitung di luar kondisi agar tidak ter-short-circuit oleh !$user.
        $hash = $user?->password ?? '$2y$12$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';
        $passwordOk = Hash::check($data['password'], $hash);
        if (! $user || ! $passwordOk) {
            RateLimiter::hit($throttleKey, self::LOGIN_DECAY_SECONDS);
            return response()->json(['message' => 'Email atau kata sandi salah.'], 401);
        }

        RateLimiter::clear($throttleKey);
        $minutes = (int) config('sanctum.expiration', 720);
        $token = $user->createToken('admin', ['*'], now()->addMinutes($minutes))->plainTextToken;
        AuditLog::record(null, $user->email, 'admin.login', 'user', $user->id, null, ['ip' => $request->ip()]);

        return response()->json(['user' => ['id'=>$user->id,'name'=>$user->name,'email'=>$user->email]])
            ->withCookie($this->tokenCookie($request, $token, $minutes));
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        // Cabut semua token: keluar berarti semua sesi admin berakhir.
        $user->tokens()->delete();
        AuditLog::record(null, $user->email, 'admin.logout', 'user', $user->id, null, ['ip' => $request->ip()]);
        return response()->json(['message' => 'Berhasil keluar.'])
            ->withCookie(cookie()->forget(self::COOKIE_NAME, '/api'));
    }

    public function me(Request $request): JsonResponse
    {
        $u = $request->user();
        return response()->json(['user' => ['id'=>$u->id,'name'=>$u->name,'email'=>$u->email]]);
    }

    private function tokenCookie(Request $request, string $token, int $minutes)
    {
        $secure = filter_var(env('COOKIE_SECURE', $request->secure() || app()->environment('production')), FILTER_VALIDATE_BOOLEAN);
        return cookie(
            self::COOKIE_NAME,
            $token,
            $minutes,
            '/api',           // cookie hanya dikirim ke endpoint API
            null,
            $secure,          // HTTPS wajib di produksi (lihat docs/DEPLOYMENT.md)
            true,             // httpOnly: JavaScript tidak bisa membaca token
            false,
            'lax'             // SameSite=Lax
        );
    }
}
