<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Field;
use App\Models\SlotBlock;
use Illuminate\Http\JsonResponse;
use App\Services\ScheduleCache;
use Illuminate\Http\Request;
class SlotBlockController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = SlotBlock::with('field')->latest('date');
        if ($request->filled('field_id')) $query->where('field_id', $request->integer('field_id'));
        return response()->json(['slot_blocks' => $query->limit(100)->get()]);
    }
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'field_id' => ['required','integer','exists:fields,id'],
            'date' => ['required','date_format:Y-m-d'],
            'start_hour' => ['required','integer','min:0','max:23'],
            'end_hour' => ['required','integer','min:1','max:24','gt:start_hour'],
            'reason' => ['nullable','in:maintenance,event'],
            'note' => ['nullable','string','max:255'],
        ]);
        $data['created_by'] = $request->user()->id;
        $block = SlotBlock::create($data);
        app(ScheduleCache::class)->bump(Field::find($data['field_id'])?->venue_id ?? 0);
        AuditLog::record(Field::find($data['field_id'])?->venue_id, $request->user()->email, 'slot_block.created', 'slot_block', $block->id, null, $data);
        return response()->json(['slot_block' => $block], 201);
    }
    public function destroy(Request $request, SlotBlock $slotBlock): JsonResponse
    {
        $venueId = $slotBlock->field?->venue_id ?? 0;
        $slotBlock->delete();
        app(ScheduleCache::class)->bump($venueId);
        return response()->json(['message' => 'Blokir slot dihapus.']);
    }
}
