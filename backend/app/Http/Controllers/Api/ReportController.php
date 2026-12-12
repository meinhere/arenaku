<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\BookingSlot;
use App\Models\Payment;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class ReportController extends Controller
{
    public function summary(Request $request): JsonResponse
    {
        $data = $request->validate([
            'from' => ['nullable','date_format:Y-m-d'], 'to' => ['nullable','date_format:Y-m-d'],
        ]);
        $from = $data['from'] ?? CarbonImmutable::now('Asia/Jakarta')->startOfMonth()->toDateString();
        $to = $data['to'] ?? CarbonImmutable::now('Asia/Jakarta')->endOfMonth()->toDateString();

        $revenue = (int) Payment::whereIn('kind', ['dp','settlement'])
            ->whereBetween(DB::raw('DATE(paid_at)'), [$from, $to])->sum('amount')
            - (int) Payment::where('kind', 'refund')->whereBetween(DB::raw('DATE(paid_at)'), [$from, $to])->sum('amount');

        $bookingsCount = Booking::whereBetween('date', [$from, $to])->whereIn('status', ['hold','confirmed','completed'])->count();
        $bookedHours = BookingSlot::where('active', true)->whereBetween('date', [$from, $to])->count();

        // Kapasitas jam: total jam operasional semua lapangan aktif dalam rentang.
        $days = CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to)) + 1;
        $capacity = 0;
        foreach (\App\Models\Field::where('is_active', true)->with('operatingHours')->get() as $field) {
            for ($i = 0; $i < $days; $i++) {
                $d = CarbonImmutable::parse($from)->addDays($i);
                $h = $field->operatingHours->firstWhere('day_of_week', $d->dayOfWeek);
                if ($h) $capacity += max(0, $h->close_hour - $h->open_hour);
            }
        }
        $occupancy = $capacity > 0 ? round($bookedHours / $capacity * 100, 1) : 0;

        $peakHours = BookingSlot::where('active', true)->whereBetween('date', [$from, $to])
            ->select('hour_start', DB::raw('COUNT(*) as total'))
            ->groupBy('hour_start')->orderByDesc('total')->limit(5)->get()
            ->map(fn ($r) => ['hour' => (int) $r->hour_start, 'bookings' => (int) $r->total])->values();

        $arrears = Booking::with(['field','customer','payments'])
            ->whereIn('status', ['confirmed','completed'])
            ->whereBetween('date', [$from, $to])->get()
            ->filter(fn (Booking $b) => $b->outstandingAmount() > 0)
            ->map(fn (Booking $b) => [
                'code'=>$b->code,'customer'=>$b->customer->name,'phone_wa'=>$b->customer->phone_wa,
                'field'=>$b->field->name,'date'=>$b->date->toDateString(),
                'outstanding_amount'=>$b->outstandingAmount(),
            ])->values();

        return response()->json([
            'period' => ['from'=>$from,'to'=>$to],
            'revenue' => $revenue,
            'bookings_count' => $bookingsCount,
            'booked_hours' => $bookedHours,
            'capacity_hours' => $capacity,
            'occupancy_percent' => $occupancy,
            'peak_hours' => $peakHours,
            'arrears' => $arrears,
            'arrears_total' => (int) $arrears->sum('outstanding_amount'),
        ]);
    }
}
