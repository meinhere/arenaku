<?php

namespace App\Services;

use App\Models\BookingSlot;
use App\Models\Field;
use Carbon\CarbonImmutable;

/**
 * Membangun grid jadwal publik: per hari, per jam, status slot dan tarif.
 * Status: available | booked | hold | member | maintenance | closed | past
 */
class ScheduleService
{
    public function __construct(private PricingService $pricing, private BookingService $bookings) {}

    public function build(Field $field, CarbonImmutable $startDate, int $days = 7): array
    {
        // Lepas hold kedaluwarsa sebelum grid dirender agar slot langsung terlihat kosong.
        $this->bookings->sweepExpiredHolds();

        $result = [];
        for ($i = 0; $i < $days; $i++) {
            $date = $startDate->addDays($i);
            $result[] = $this->buildDay($field, $date);
        }
        return $result;
    }

    private function buildDay(Field $field, CarbonImmutable $date): array
    {
        $dateStr = $date->toDateString();
        $hours = $field->operatingHours()->where('day_of_week', $date->dayOfWeek)->first();
        $now = CarbonImmutable::now($field->venue->timezone);
        $isToday = $date->isSameDay($now);
        $currentHour = (int) $now->format('H');

        $slots = BookingSlot::with('booking')
            ->where('field_id', $field->id)->where('date', $dateStr)->where('active', true)
            ->get()->keyBy('hour_start');
        $blocks = $field->slotBlocks()->where('date', $dateStr)->get();
        $memberSchedules = $field->memberSchedules()
            ->where('day_of_week', $date->dayOfWeek)
            ->where('valid_from', '<=', $dateStr)->where('valid_until', '>=', $dateStr)->get();

        $daySlots = [];
        $open = $hours?->open_hour ?? 0;
        $close = $hours?->close_hour ?? 0;
        for ($h = $open; $h < $close; $h++) {
            $status = 'available';
            if ($date->lt($now->startOfDay()) || ($isToday && $h <= $currentHour)) {
                $status = 'past';
            } elseif ($slots->has($h)) {
                $status = $slots[$h]->booking->status === 'hold' ? 'hold' : 'booked';
            } elseif ($blocks->first(fn ($b) => $h >= $b->start_hour && $h < $b->end_hour)) {
                $status = 'maintenance';
            } elseif ($memberSchedules->first(fn ($m) => $h >= $m->start_hour && $h < $m->end_hour)) {
                $status = 'member';
            }
            $price = null;
            try {
                $price = $this->pricing->priceForHour($field, $date, $h);
            } catch (\Throwable) {
                $price = null;
            }
            $daySlots[] = ['hour' => $h, 'status' => $status, 'price' => $price];
        }

        return [
            'date' => $dateStr,
            'day_name' => $date->locale('id')->isoFormat('dddd'),
            'day_type' => $this->pricing->dayType($date),
            'open_hour' => $open,
            'close_hour' => $close,
            'slots' => $daySlots,
        ];
    }
}
