<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Field;
use App\Models\Venue;
use Illuminate\Http\JsonResponse;
use App\Services\ScheduleCache;
use Illuminate\Http\Request;
class FieldController extends Controller
{
    public function index(): JsonResponse
    {
        $venue = Venue::firstOrFail();
        $fields = Field::where('venue_id', $venue->id)->with(['operatingHours','priceRules'])->get();
        return response()->json(['fields' => $fields]);
    }
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required','string','max:100'], 'surface' => ['nullable','string','max:50'],
            'open_hour' => ['nullable','integer','min:0','max:23'], 'close_hour' => ['nullable','integer','min:1','max:24'],
        ]);
        $venue = Venue::firstOrFail();
        $field = Field::create(['venue_id'=>$venue->id,'name'=>$data['name'],'surface'=>$data['surface']??null,'is_active'=>true]);
        for ($d = 0; $d < 7; $d++) {
            $field->operatingHours()->create(['day_of_week'=>$d,'open_hour'=>$data['open_hour']??8,'close_hour'=>$data['close_hour']??23]);
        }
        app(ScheduleCache::class)->bump($venue->id);
        AuditLog::record($venue->id, $request->user()->email, 'field.created', 'field', $field->id, null, ['name'=>$field->name]);
        return response()->json(['field' => $field->load(['operatingHours','priceRules'])], 201);
    }
    public function update(Request $request, Field $field): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes','string','max:100'], 'surface' => ['nullable','string','max:50'],
            'is_active' => ['sometimes','boolean'],
            'open_hour' => ['nullable','integer','min:0','max:23'], 'close_hour' => ['nullable','integer','min:1','max:24'],
        ]);
        $before = $field->only(['name','surface','is_active']);
        $field->update(array_filter($data, fn ($k) => in_array($k, ['name','surface','is_active'], true), ARRAY_FILTER_USE_KEY));
        if (isset($data['open_hour']) || isset($data['close_hour'])) {
            $field->operatingHours()->update([
                'open_hour' => $data['open_hour'] ?? $field->operatingHours()->first()?->open_hour ?? 8,
                'close_hour' => $data['close_hour'] ?? $field->operatingHours()->first()?->close_hour ?? 23,
            ]);
        }
        app(ScheduleCache::class)->bump($field->venue_id);
        AuditLog::record($field->venue_id, $request->user()->email, 'field.updated', 'field', $field->id, $before, $field->only(['name','surface','is_active']));
        return response()->json(['field' => $field->fresh(['operatingHours','priceRules'])]);
    }
    public function destroy(Request $request, Field $field): JsonResponse
    {
        // Soft delete: data transaksi lama tetap utuh.
        $field->delete();
        app(ScheduleCache::class)->bump($field->venue_id);
        AuditLog::record($field->venue_id, $request->user()->email, 'field.deleted', 'field', $field->id);
        return response()->json(['message' => 'Lapangan dihapus.']);
    }
}
