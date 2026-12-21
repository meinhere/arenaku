<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\PublicCacheHeaders;
use App\Http\Controllers\Controller;
use App\Services\PublicVenuePayload;
use App\Services\ScheduleService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Satu respons untuk muatan awal halaman publik: info venue, daftar
 * lapangan, dan grid jadwal 7 hari lapangan pertama. Menggantikan
 * pasangan request /venue lalu /schedule yang berurutan (waterfall),
 * terutama terasa saat backend baru bangun dari cold start.
 */
class BootstrapController extends Controller
{
    use PublicCacheHeaders;

    public function index(Request $request, PublicVenuePayload $payload, ScheduleService $schedule): JsonResponse
    {
        $venue = $payload->venue();
        $firstField = $venue->fields->first();

        $data = $payload->build($venue);
        $data['schedule'] = $firstField === null ? null : [
            'field' => ['id' => $firstField->id, 'name' => $firstField->name],
            'days' => $schedule->build(
                $firstField,
                CarbonImmutable::now($venue->timezone)->startOfDay(),
                7,
            ),
        ];

        return $this->cachedJson($request, $data);
    }
}
