<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\Venue;
use App\Services\PhoneNumber;
use App\Services\ScheduleCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
class SettingsController extends Controller
{
    public function show(): JsonResponse
    {
        $venue = Venue::firstOrFail();
        return response()->json(['settings' => [
            'name'=>$venue->name,'address'=>$venue->address,'whatsapp_admin'=>$venue->whatsapp_admin,
            'dp_percent'=>$venue->dp_percent,'hold_minutes'=>$venue->hold_minutes,
            'payment_instructions'=>$venue->setting('payment_instructions'),
        ]]);
    }
    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes','string','max:100'],
            'address' => ['nullable','string','max:255'],
            'whatsapp_admin' => ['sometimes','string','max:20'],
            'dp_percent' => ['sometimes','integer','min:0','max:100'],
            'hold_minutes' => ['sometimes','integer','min:5','max:1440'],
            'payment_instructions' => ['nullable','string','max:500'],
        ]);
        if (isset($data['whatsapp_admin'])) {
            if (! PhoneNumber::isValid($data['whatsapp_admin'])) {
                throw ValidationException::withMessages(['whatsapp_admin' => 'Nomor WhatsApp admin tidak valid.']);
            }
            $data['whatsapp_admin'] = PhoneNumber::normalize($data['whatsapp_admin']);
        }
        $venue = Venue::firstOrFail();
        $before = $venue->only(['name','address','whatsapp_admin','dp_percent','hold_minutes']);
        $venue->update(array_filter($data, fn ($k) => $k !== 'payment_instructions', ARRAY_FILTER_USE_KEY));
        if (array_key_exists('payment_instructions', $data)) {
            Setting::updateOrCreate(['venue_id'=>$venue->id,'key'=>'payment_instructions'], ['value'=>$data['payment_instructions']]);
        }
        app(ScheduleCache::class)->bump($venue->id);
        AuditLog::record($venue->id, $request->user()->email, 'settings.updated', 'venue', $venue->id, $before, $data);
        return $this->show();
    }
}
