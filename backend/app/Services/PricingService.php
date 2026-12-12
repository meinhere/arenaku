<?php
namespace App\Services;
use App\Models\Field;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
/** Perhitungan tarif server-side dari price_rules (snapshot saat booking dibuat). */
class PricingService
{
    public function dayType(CarbonImmutable $date): string
    {
        return $date->isWeekend() ? 'weekend' : 'weekday';
    }
    /** Tarif per jam untuk satu jam tertentu; melempar bila aturan tidak ditemukan. */
    public function priceForHour(Field $field, CarbonImmutable $date, int $hour): int
    {
        $rule = $field->priceRules()
            ->where('day_type', $this->dayType($date))
            ->where('start_hour', '<=', $hour)
            ->where('end_hour', '>', $hour)
            ->first();
        if (! $rule) {
            throw new InvalidArgumentException("Tarif untuk jam {$hour}:00 belum diatur untuk lapangan ini.");
        }
        return (int) $rule->price_per_hour;
    }
    /** Total untuk rentang jam [startHour, endHour). */
    public function totalFor(Field $field, CarbonImmutable $date, int $startHour, int $endHour): int
    {
        $total = 0;
        for ($h = $startHour; $h < $endHour; $h++) {
            $total += $this->priceForHour($field, $date, $h);
        }
        return $total;
    }
    /** DP = persen dari total, dibulatkan ke atas ke rupiah utuh, tidak melebihi total. */
    public function dpFor(int $total, int $dpPercent): int
    {
        $dp = (int) ceil($total * $dpPercent / 100);
        return min($dp, $total);
    }
}
