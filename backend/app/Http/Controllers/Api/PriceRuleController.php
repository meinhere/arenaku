<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Field;
use App\Models\PriceRule;
use Illuminate\Http\JsonResponse;
use App\Services\ScheduleCache;
use Illuminate\Http\Request;
class PriceRuleController extends Controller
{
    public function store(Request $request, Field $field): JsonResponse
    {
        $data = $request->validate([
            'day_type' => ['required','in:weekday,weekend'],
            'start_hour' => ['required','integer','min:0','max:23'],
            'end_hour' => ['required','integer','min:1','max:24','gt:start_hour'],
            'price_per_hour' => ['required','integer','min:0'],
        ]);
        $rule = $field->priceRules()->create($data);
        app(ScheduleCache::class)->bump($field->venue_id);
        AuditLog::record($field->venue_id, $request->user()->email, 'price_rule.created', 'price_rule', $rule->id, null, $data);
        return response()->json(['price_rule' => $rule], 201);
    }
    public function update(Request $request, PriceRule $priceRule): JsonResponse
    {
        $data = $request->validate([
            'day_type' => ['sometimes','in:weekday,weekend'],
            'start_hour' => ['sometimes','integer','min:0','max:23'],
            'end_hour' => ['sometimes','integer','min:1','max:24'],
            'price_per_hour' => ['sometimes','integer','min:0'],
        ]);
        $before = $priceRule->only(['day_type','start_hour','end_hour','price_per_hour']);
        $priceRule->update($data);
        app(ScheduleCache::class)->bump($priceRule->field->venue_id);
        AuditLog::record($priceRule->field->venue_id, $request->user()->email, 'price_rule.updated', 'price_rule', $priceRule->id, $before, $data);
        return response()->json(['price_rule' => $priceRule]);
    }
    public function destroy(Request $request, PriceRule $priceRule): JsonResponse
    {
        $venueId = $priceRule->field->venue_id;
        $priceRule->delete();
        app(ScheduleCache::class)->bump($venueId);
        return response()->json(['message' => 'Aturan tarif dihapus.']);
    }
}
