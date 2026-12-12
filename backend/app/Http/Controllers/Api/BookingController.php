<?php
namespace App\Http\Controllers\Api;
use App\Exceptions\SlotConflictException;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreBookingRequest;
use App\Models\Booking;
use App\Models\Field;
use App\Models\Venue;
use App\Services\BookingService;
use Illuminate\Http\JsonResponse;
use InvalidArgumentException;
class BookingController extends Controller
{
    public function store(StoreBookingRequest $request, BookingService $bookings): JsonResponse
    {
        $venue = Venue::firstOrFail();
        $field = Field::where('venue_id', $venue->id)->findOrFail($request->integer('field_id'));
        try {
            $booking = $bookings->createBooking(
                $venue, $field,
                $request->string('customer_name'), $request->string('customer_wa'),
                $request->string('date'), $request->integer('start_hour'), $request->integer('end_hour'),
                'public', null, false, $request->input('note'),
            );
        } catch (SlotConflictException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        return response()->json([
            'booking' => $this->presentPublic($booking),
            'whatsapp_url' => $this->whatsappUrl($venue, $booking),
        ], 201);
    }
    public function show(string $code): JsonResponse
    {
        $booking = Booking::with(['field','customer','payments'])->where('code', $code)->firstOrFail();
        return response()->json(['booking' => $this->presentPublic($booking)]);
    }

    /**
     * Presentasi untuk endpoint publik: hanya data yang perlu diketahui pemegang kode
     * (status, jadwal, sisa bayar). Nomor WA disamarkan dan catatan/internal tidak
     * dibocorkan, agar kode booking yang bocor tidak membuka data pribadi pelanggan.
     */
    public static function presentPublic(Booking $b): array
    {
        return [
            'code' => $b->code,
            'field' => ['id' => $b->field->id, 'name' => $b->field->name],
            'customer' => ['name' => $b->customer->name, 'phone_wa_masked' => \App\Services\PhoneNumber::mask($b->customer->phone_wa)],
            'date' => $b->date->toDateString(), 'start_hour' => $b->start_hour, 'end_hour' => $b->end_hour,
            'total_amount' => $b->total_amount, 'dp_amount' => $b->dp_amount,
            'paid_amount' => $b->paidAmount(), 'outstanding_amount' => $b->outstandingAmount(),
            'status' => $b->status, 'hold_expires_at' => $b->hold_expires_at?->toIso8601String(),
            'created_at' => $b->created_at->toIso8601String(),
        ];
    }
    public static function present(Booking $b): array
    {
        return [
            'id' => $b->id, 'code' => $b->code,
            'field' => ['id' => $b->field->id, 'name' => $b->field->name],
            'customer' => ['name' => $b->customer->name, 'phone_wa' => $b->customer->phone_wa],
            'date' => $b->date->toDateString(), 'start_hour' => $b->start_hour, 'end_hour' => $b->end_hour,
            'total_amount' => $b->total_amount, 'dp_amount' => $b->dp_amount,
            'paid_amount' => $b->paidAmount(), 'outstanding_amount' => $b->outstandingAmount(),
            'status' => $b->status, 'hold_expires_at' => $b->hold_expires_at?->toIso8601String(),
            'source' => $b->source, 'note' => $b->note,
            'created_at' => $b->created_at->toIso8601String(),
        ];
    }
    private function whatsappUrl(Venue $venue, Booking $b): string
    {
        $jam = sprintf('%02d.00–%02d.00', $b->start_hour, $b->end_hour);
        $tgl = $b->date->locale('id')->isoFormat('dddd, D MMMM YYYY');
        $msg = "Halo admin {$venue->name}, saya {$b->customer->name} baru booking lapangan.\n"
            ."Kode booking: {$b->code}\nLapangan: {$b->field->name}\nJadwal: {$tgl}, {$jam}\n"
            ."Total: Rp".number_format($b->total_amount, 0, ',', '.')."\nDP: Rp".number_format($b->dp_amount, 0, ',', '.')."\n"
            ."Saya akan transfer DP dan kirim buktinya di sini. Terima kasih.";
        return 'https://wa.me/'.$venue->whatsapp_admin.'?text='.urlencode($msg);
    }
}
