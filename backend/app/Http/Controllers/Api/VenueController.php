<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Models\Venue;
use Illuminate\Http\JsonResponse;
/** Informasi publik venue (satu venue untuk instalasi ini). */
class VenueController extends Controller
{
    public function show(): JsonResponse
    {
        $venue = Venue::with(['fields' => fn ($q) => $q->where('is_active', true)->with(['operatingHours','priceRules'])])->firstOrFail();
        return response()->json([
            'venue' => [
                'name' => $venue->name, 'address' => $venue->address,
                'whatsapp_admin' => $venue->whatsapp_admin,
                'dp_percent' => $venue->dp_percent, 'hold_minutes' => $venue->hold_minutes,
                'timezone' => $venue->timezone,
                'payment_instructions' => $venue->setting('payment_instructions', 'Transfer DP lalu kirim bukti pembayaran via WhatsApp.'),
            ],
            'fields' => $venue->fields->map(fn ($f) => [
                'id' => $f->id, 'name' => $f->name, 'surface' => $f->surface,
                'operating_hours' => $f->operatingHours->map(fn ($h) => ['day_of_week'=>$h->day_of_week,'open_hour'=>$h->open_hour,'close_hour'=>$h->close_hour])->values(),
                'price_rules' => $f->priceRules->map(fn ($r) => ['id'=>$r->id,'day_type'=>$r->day_type,'start_hour'=>$r->start_hour,'end_hour'=>$r->end_hour,'price_per_hour'=>$r->price_per_hour])->values(),
            ])->values(),
        ]);
    }
}
