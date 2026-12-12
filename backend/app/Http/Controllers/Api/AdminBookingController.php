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
use Illuminate\Http\Request;
use InvalidArgumentException;

class AdminBookingController extends Controller
{
    public function index(Request $request, BookingService $bookings): JsonResponse
    {
        $bookings->sweepExpiredHolds();
        $query = Booking::with(['field', 'customer', 'payments'])->latest('date')->latest('start_hour');
        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }
        if ($request->filled('date')) {
            $query->where('date', $request->string('date'));
        }
        if ($request->filled('field_id')) {
            $query->where('field_id', $request->integer('field_id'));
        }
        $items = $query->limit(200)->get()->map(fn (Booking $b) => BookingController::present($b));
        return response()->json(['bookings' => $items]);
    }

    /** Booking manual oleh admin (langsung confirmed). */
    public function store(StoreBookingRequest $request, BookingService $bookings): JsonResponse
    {
        $venue = Venue::firstOrFail();
        $field = Field::where('venue_id', $venue->id)->findOrFail($request->integer('field_id'));
        try {
            $booking = $bookings->createBooking(
                $venue, $field,
                $request->string('customer_name'), $request->string('customer_wa'),
                $request->string('date'), $request->integer('start_hour'), $request->integer('end_hour'),
                'admin', $request->user(), true, $request->input('note'),
            );
        } catch (SlotConflictException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        return response()->json(['booking' => BookingController::present($booking)], 201);
    }

    public function confirmDp(Request $request, Booking $booking, BookingService $bookings): JsonResponse
    {
        $data = $request->validate(['method' => ['nullable', 'in:transfer,qris,cash']]);
        try {
            $booking = $bookings->confirmDp($booking, $request->user(), $data['method'] ?? 'transfer');
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        return response()->json(['booking' => BookingController::present($booking)]);
    }

    /** Catat pembayaran: kind dp|settlement|refund. */
    public function recordPayment(Request $request, Booking $booking, BookingService $bookings): JsonResponse
    {
        $data = $request->validate([
            'kind' => ['required', 'in:dp,settlement,refund'],
            'amount' => ['required', 'integer', 'min:1'],
            'method' => ['nullable', 'in:transfer,qris,cash'],
        ]);
        try {
            $booking = $bookings->recordPayment($booking, $data['kind'], $data['amount'], $data['method'] ?? 'transfer', $request->user());
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        return response()->json(['booking' => BookingController::present($booking)]);
    }

    public function cancel(Request $request, Booking $booking, BookingService $bookings): JsonResponse
    {
        $booking = $bookings->cancel($booking, $request->user());
        return response()->json(['booking' => BookingController::present($booking)]);
    }
}
