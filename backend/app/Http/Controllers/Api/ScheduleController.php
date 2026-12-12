<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Models\Field;
use App\Services\ScheduleService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
class ScheduleController extends Controller
{
    public function index(Request $request, ScheduleService $schedule): JsonResponse
    {
        $data = $request->validate([
            'field_id' => ['required','integer','exists:fields,id'],
            'start_date' => ['nullable','date_format:Y-m-d'],
            'days' => ['nullable','integer','min:1','max:14'],
        ]);
        $field = Field::with('venue')->findOrFail($data['field_id']);
        $start = isset($data['start_date'])
            ? CarbonImmutable::parse($data['start_date'], $field->venue->timezone)
            : CarbonImmutable::now($field->venue->timezone)->startOfDay();
        $payload = [
            'field' => ['id' => $field->id, 'name' => $field->name],
            'days' => $schedule->build($field, $start, $data['days'] ?? 7),
        ];

        // Jadwal bersifat publik: izinkan cache browser/CDN singkat dan
        // revalidasi murah lewat ETag. Isi berubah → ETag berubah → 200 baru;
        // isi sama → 304 tanpa body.
        $etag = '"'.md5(json_encode($payload)).'"';
        if ($request->header('If-None-Match') === $etag) {
            return response()->json(null, 304)
                ->header('ETag', $etag)
                ->header('Cache-Control', 'public, max-age=30, stale-while-revalidate=30');
        }

        return response()->json($payload)
            ->header('ETag', $etag)
            ->header('Cache-Control', 'public, max-age=30, stale-while-revalidate=30');
    }
}
