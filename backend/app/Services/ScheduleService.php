<?php

namespace App\Services;

use App\Models\BookingSlot;
use App\Models\Field;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Membangun grid jadwal publik: per hari, per jam, status slot dan tarif.
 * Status: available | booked | hold | member | maintenance | closed | past
 *
 * Performa: seluruh data rentang tanggal dimuat dalam segelintir query
 * (jam operasional, slot aktif, blokir, jadwal member, price_rules),
 * lalu grid dirender di memori. Hasilnya di-cache 45 detik per
 * venue+lapangan+rentang; mutasi apa pun menaikkan versi cache venue
 * (lihat ScheduleCache) sehingga grid segar langsung terbaca.
 */
class ScheduleService
{
    public function __construct(
        private PricingService $pricing,
        private BookingService $bookings,
        private ScheduleCache $cache,
    ) {}

    public function build(Field $field, CarbonImmutable $startDate, int $days = 7): array
    {
        // Lepas hold kedaluwarsa sebelum grid dirender agar slot langsung terlihat kosong.
        // Sweep yang benar-benar melepas hold membatalkan cache lewat cancel(),
        // jadi pemeriksaan ini tetap aman sebelum membaca cache.
        $this->bookings->sweepExpiredHolds();

        $key = $this->cache->gridKey($field->venue_id, $field->id, $startDate->toDateString(), $days);

        return Cache::remember($key, ScheduleCache::TTL_SECONDS, fn () => $this->buildFresh($field, $startDate, $days));
    }

    private function buildFresh(Field $field, CarbonImmutable $startDate, int $days): array
    {
        $endDate = $startDate->addDays($days - 1);
        $startStr = $startDate->toDateString();
        $endStr = $endDate->toDateString();

        // Muat sekali untuk seluruh rentang (dulu: 4 query per hari + 1 query tarif per jam).
        $hoursByDay = $field->operatingHours()->get()->keyBy('day_of_week');
        $rules = $this->pricing->rulesFor($field);
        $slotsByDateHour = BookingSlot::with('booking:id,status')
            ->where('field_id', $field->id)
            ->whereBetween('date', [$startStr, $endStr])
            ->where('active', true)
            ->get()
            ->groupBy(fn ($s) => $s->date->toDateString())
            ->map(fn ($daySlots) => $daySlots->keyBy('hour_start'));
        $blocksByDate = $field->slotBlocks()
            ->whereBetween('date', [$startStr, $endStr])
            ->get()
            ->groupBy(fn ($b) => $b->date->toDateString());
        $memberSchedules = $field->memberSchedules()
            ->where('valid_from', '<=', $endStr)
            ->where('valid_until', '>=', $startStr)
            ->get();

        $now = CarbonImmutable::now($field->venue->timezone);
        $currentHour = (int) $now->format('H');

        $result = [];
        for ($i = 0; $i < $days; $i++) {
            $date = $startDate->addDays($i);
            $dateStr = $date->toDateString();
            $hours = $hoursByDay->get($date->dayOfWeek);
            $isToday = $date->isSameDay($now);
            $slots = $slotsByDateHour->get($dateStr, collect());
            $blocks = $blocksByDate->get($dateStr, collect());
            $dayMembers = $memberSchedules->filter(fn ($m) => $m->day_of_week === $date->dayOfWeek
                && $m->valid_from->toDateString() <= $dateStr
                && $m->valid_until->toDateString() >= $dateStr);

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
                } elseif ($dayMembers->first(fn ($m) => $h >= $m->start_hour && $h < $m->end_hour)) {
                    $status = 'member';
                }
                $price = null;
                try {
                    $price = $this->pricing->priceFromRules($rules, $date, $h);
                } catch (\Throwable) {
                    $price = null;
                }
                $daySlots[] = ['hour' => $h, 'status' => $status, 'price' => $price];
            }

            $result[] = [
                'date' => $dateStr,
                'day_name' => $date->locale('id')->isoFormat('dddd'),
                'day_type' => $this->pricing->dayType($date),
                'open_hour' => $open,
                'close_hour' => $close,
                'slots' => $daySlots,
            ];
        }

        return $result;
    }
}
