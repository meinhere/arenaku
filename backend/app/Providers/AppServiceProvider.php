<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $tooMany = fn (Request $request, array $headers) => response()->json([
            'message' => 'Terlalu banyak permintaan. Silakan tunggu sebentar lalu coba lagi.',
            'retry_after' => isset($headers['Retry-After']) ? (int) $headers['Retry-After'] : 60,
        ], 429, $headers);

        // Booking publik: cegah spam penahan slot dari satu alamat IP.
        RateLimiter::for('booking-create', fn (Request $request) => Limit::perMinute(10)
            ->by($request->ip())
            ->response($tooMany));

        // Cek booking by kode: cegah enumerasi kode booking.
        RateLimiter::for('booking-lookup', fn (Request $request) => Limit::perMinute(20)
            ->by($request->ip())
            ->response($tooMany));

        // Endpoint admin: longgar untuk pemakaian normal, tetap menahan penyalahgunaan.
        RateLimiter::for('admin', fn (Request $request) => Limit::perMinute(120)
            ->by($request->user()?->id ?: $request->ip())
            ->response($tooMany));

        // Backstop kasar untuk login (lockout per email+IP ada di AuthController).
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(10)
            ->by($request->ip())
            ->response($tooMany));

        // Sweep internal: scheduler sah memanggil tiap 5 menit; batas ini
        // hanya menahan penebakan rahasia dari satu IP.
        RateLimiter::for('sweep', fn (Request $request) => Limit::perMinute(30)
            ->by($request->ip())
            ->response($tooMany));
    }
}
