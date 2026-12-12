<?php

namespace Database\Seeders;

use App\Models\Booking;
use App\Models\BookingSlot;
use App\Models\Customer;
use App\Models\Field;
use App\Models\Member;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\SlotBlock;
use App\Models\User;
use App\Models\Venue;
use App\Services\PricingService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Data demo lokal (brand dummy ArenaKu). Semua tanggal relatif terhadap hari ini
 * agar jadwal 7 hari selalu terlihat hidup. JANGAN dipakai di produksi klien.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        // Penjaga produksi: data demo (termasuk password admin default) tidak boleh
        // terpasang diam-diam di server klien. Di produksi wajib isi ADMIN_PASSWORD
        // dengan kata sandi kuat, dan seeder demo sebaiknya tidak dijalankan sama sekali.
        $adminPassword = env('ADMIN_PASSWORD');
        if (app()->environment('production')) {
            if (! $adminPassword || $adminPassword === 'password' || strlen($adminPassword) < 12) {
                throw new \RuntimeException(
                    'DemoSeeder ditolak di produksi: isi ADMIN_PASSWORD dengan kata sandi kuat (minimal 12 karakter) '
                    .'di .env, atau jangan jalankan seeder demo di server produksi.'
                );
            }
        }

        $venue = Venue::create([
            'name' => 'ArenaKu Futsal',
            'slug' => 'arenaku',
            'address' => 'Jl. Contoh No. 1 (alamat demo)',
            'whatsapp_admin' => '6281200000000',
            'dp_percent' => 50,
            'hold_minutes' => 60,
            'timezone' => 'Asia/Jakarta',
        ]);
        Setting::create(['venue_id' => $venue->id, 'key' => 'payment_instructions', 'value' => 'Transfer DP ke rekening demo lalu kirim bukti pembayaran via WhatsApp.']);

        $admin = User::create([
            'name' => 'Admin ArenaKu',
            'email' => 'admin@arenaku.test',
            'password' => Hash::make($adminPassword ?: 'password'), // demo lokal saja; di produksi wajib ADMIN_PASSWORD kuat (lihat penjaga di atas)
        ]);

        $fields = [];
        foreach ([['Futsal A', 'Vinyl'], ['Futsal B', 'Rumput sintetis']] as [$name, $surface]) {
            $field = Field::create(['venue_id' => $venue->id, 'name' => $name, 'surface' => $surface, 'is_active' => true]);
            for ($d = 0; $d < 7; $d++) {
                $field->operatingHours()->create(['day_of_week' => $d, 'open_hour' => 8, 'close_hour' => 23]);
            }
            // Tarif: weekday siang 100rb, weekday malam 130rb, weekend 150rb (Futsal B sedikit lebih murah)
            $disc = $name === 'Futsal B' ? 20000 : 0;
            $field->priceRules()->createMany([
                ['day_type' => 'weekday', 'start_hour' => 8, 'end_hour' => 16, 'price_per_hour' => 100000 - $disc],
                ['day_type' => 'weekday', 'start_hour' => 16, 'end_hour' => 23, 'price_per_hour' => 130000 - $disc],
                ['day_type' => 'weekend', 'start_hour' => 8, 'end_hour' => 23, 'price_per_hour' => 150000 - $disc],
            ]);
            $fields[] = $field;
        }

        $today = CarbonImmutable::now('Asia/Jakarta')->startOfDay();
        $pricing = app(PricingService::class);

        $makeBooking = function (Field $field, string $name, string $wa, CarbonImmutable $date, int $start, int $end, string $status, bool $paidDp = false, bool $paidFull = false) use ($venue, $pricing, $admin) {
            $customer = Customer::firstOrCreate(['venue_id' => $venue->id, 'phone_wa' => $wa], ['name' => $name]);
            $total = $pricing->totalFor($field, $date, $start, $end);
            $booking = Booking::create([
                'venue_id' => $venue->id, 'field_id' => $field->id, 'customer_id' => $customer->id,
                'code' => 'ARK-'.$date->format('Ymd').'-'.self::randomCodeSuffix(),
                'date' => $date->toDateString(), 'start_hour' => $start, 'end_hour' => $end,
                'total_amount' => $total, 'dp_amount' => $pricing->dpFor($total, 50),
                'status' => $status,
                'hold_expires_at' => $status === 'hold' ? now('Asia/Jakarta')->addMinutes(45) : null,
                'source' => 'public', 'created_by' => $admin->id,
            ]);
            for ($h = $start; $h < $end; $h++) {
                BookingSlot::create([
                    'booking_id' => $booking->id, 'field_id' => $field->id,
                    'date' => $date->toDateString(), 'hour_start' => $h, 'active' => true,
                    'slot_key' => BookingSlot::keyFor($field->id, $date->toDateString(), $h),
                ]);
            }
            if ($paidDp || $paidFull) {
                Payment::create(['booking_id' => $booking->id, 'kind' => 'dp', 'amount' => $booking->dp_amount, 'method' => 'transfer', 'paid_at' => now(), 'recorded_by' => $admin->id]);
            }
            if ($paidFull) {
                Payment::create(['booking_id' => $booking->id, 'kind' => 'settlement', 'amount' => $total - $booking->dp_amount, 'method' => 'qris', 'paid_at' => now(), 'recorded_by' => $admin->id]);
            }
            return $booking;
        };

        // Contoh booking berbagai status dalam 7 hari ke depan
        $makeBooking($fields[0], 'Rudi Hartono', '6281211111111', $today, 19, 21, 'confirmed', paidDp: true);
        $makeBooking($fields[0], 'Bima Pratama', '6281222222222', $today->addDay(), 20, 22, 'hold');
        $makeBooking($fields[0], 'Sari Wulandari', '6281233333333', $today->addDays(2), 16, 18, 'confirmed', paidFull: true);
        $makeBooking($fields[1], 'Dedi Kurniawan', '6281244444444', $today->addDay(), 19, 20, 'confirmed', paidDp: true);
        $makeBooking($fields[1], 'Agus Salim', '6281255555555', $today->addDays(3), 18, 20, 'confirmed'); // contoh tunggakan
        $makeBooking($fields[1], 'Fitri Rahmawati', '6281266666666', $today->addDays(4), 15, 17, 'hold');

        // Dua member rutin
        $memberData = [
            ['Garuda FC', 'Andi Wijaya', '6281277777777', $fields[0], 1, 19, 21], // Senin
            ['Bintang Timur', 'Yusuf Hamdani', '6281288888888', $fields[1], 3, 20, 22], // Rabu
        ];
        foreach ($memberData as [$team, $name, $wa, $field, $dow, $start, $end]) {
            $customer = Customer::firstOrCreate(['venue_id' => $venue->id, 'phone_wa' => $wa], ['name' => $name]);
            $member = Member::create([
                'venue_id' => $venue->id, 'customer_id' => $customer->id, 'team_name' => $team,
                'tier' => 'Reguler', 'active_from' => $today->subMonth()->toDateString(), 'active_until' => $today->addMonths(2)->toDateString(),
            ]);
            $member->schedules()->create([
                'field_id' => $field->id, 'day_of_week' => $dow, 'start_hour' => $start, 'end_hour' => $end,
                'valid_from' => $today->subMonth()->toDateString(), 'valid_until' => $today->addMonths(2)->toDateString(),
            ]);
        }

        // Satu blokir maintenance
        SlotBlock::create([
            'field_id' => $fields[1]->id, 'date' => $today->addDays(2)->toDateString(),
            'start_hour' => 8, 'end_hour' => 12, 'reason' => 'maintenance',
            'note' => 'Perbaikan jaring dan lampu (demo)', 'created_by' => $admin->id,
        ]);
    }

    /** Sufiks kode booking 8 karakter tanpa karakter ambigu (sama seperti BookingService). */
    private static function randomCodeSuffix(): string
    {
        $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
        $suffix = '';
        for ($i = 0; $i < 8; $i++) {
            $suffix .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
        return $suffix;
    }
}
