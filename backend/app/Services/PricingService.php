<?php
namespace App\Services;
use App\Models\Field;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use InvalidArgumentException;
/** Perhitungan tarif server-side dari price_rules (snapshot saat booking dibuat). */
class PricingService
{
    public function dayType(CarbonImmutable $date): string
    {
        return $date->isWeekend() ? 'weekend' : 'weekday';
    }

    /**
     * Muat seluruh price_rules lapangan dalam satu query.
     * Dipakai jalur jadwal agar harga per jam dihitung di memori,
     * bukan satu query per jam (N+1 yang terukur 139 query per grid 7 hari).
     */
    public function rulesFor(Field $field): Collection
    {
        if ($field->relationLoaded('priceRules')) {
            return $field->priceRules;
        }
        return $field->priceRules()->get();
    }

    /** Tarif per jam dari koleksi aturan yang sudah dimuat (tanpa query baru). */
    public function priceFromRules(Collection $rules, CarbonImmutable $date, int $hour): int
    {
        $dayType = $this->dayType($date);
        $rule = $rules->first(fn ($r) => $r->day_type === $dayType
            && $r->start_hour <= $hour
            && $r->end_hour > $hour);
        if (! $rule) {
            throw new InvalidArgumentException("Tarif untuk jam {$hour}:00 belum diatur untuk lapangan ini.");
        }
        return (int) $rule->price_per_hour;
    }

    /** Tarif per jam untuk satu jam tertentu; melempar bila aturan tidak ditemukan. */
    public function priceForHour(Field $field, CarbonImmutable $date, int $hour): int
    {
        if ($field->relationLoaded('priceRules')) {
            return $this->priceFromRules($field->priceRules, $date, $hour);
        }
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
        $rules = $this->rulesFor($field);
        $total = 0;
        for ($h = $startHour; $h < $endHour; $h++) {
            $total += $this->priceFromRules($rules, $date, $h);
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
