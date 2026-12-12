<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\BookingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Sweep hold kedaluwarsa untuk scheduler eksternal (GitHub Actions, cron
 * gratis, dsb.) pada hosting tanpa worker/scheduler persisten seperti
 * Render free tier.
 *
 * Keamanan: hanya menerima header X-Scheduler-Secret yang cocok dengan
 * env SCHEDULER_SECRET (perbandingan hash_equals, tahan timing attack).
 * Bila SCHEDULER_SECRET kosong, endpoint menolak semua request (fail
 * closed) — endpoint ini tidak pernah terbuka tanpa rahasia.
 *
 * Logika sweep sama persis dengan command `bookings:sweep-expired`;
 * command itu tetap menjadi jalur utama di lokal/VPS.
 */
class InternalSweepController extends Controller
{
    public function __invoke(Request $request, BookingService $bookings): JsonResponse
    {
        $secret = (string) config('app.scheduler_secret', '');
        $given = (string) $request->header('X-Scheduler-Secret', '');

        if ($secret === '' || ! hash_equals($secret, $given)) {
            return response()->json(['message' => 'Tidak diizinkan.'], 403);
        }

        $released = $bookings->sweepExpiredHolds();

        return response()->json([
            'message' => "{$released} hold kedaluwarsa dilepas.",
            'released' => $released,
        ]);
    }
}
