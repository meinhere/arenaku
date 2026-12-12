<?php

namespace Tests\Feature;

use App\Models\Field;
use App\Models\User;
use App\Models\Venue;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Mengunci perbaikan audit fundamental 12 Des 2026:
 * grid jadwal 7 hari dulu 139 query (N+1 tarif per jam), kini bulk-load
 * + cache 45 detik dengan invalidasi versi pada setiap mutasi.
 */
class SchedulePerformanceTest extends TestCase
{
    use RefreshDatabase;

    private Venue $venue;
    private Field $field;
    private User $admin;
    private CarbonImmutable $weekday;

    protected function setUp(): void
    {
        parent::setUp();
        $this->venue = Venue::create([
            'name' => 'ArenaKu Futsal', 'slug' => 'arenaku', 'whatsapp_admin' => '6281200000000',
            'dp_percent' => 50, 'hold_minutes' => 60, 'timezone' => 'Asia/Jakarta',
        ]);
        $this->field = Field::create(['venue_id' => $this->venue->id, 'name' => 'Futsal A', 'is_active' => true]);
        for ($d = 0; $d < 7; $d++) {
            $this->field->operatingHours()->create(['day_of_week' => $d, 'open_hour' => 8, 'close_hour' => 23]);
        }
        $this->field->priceRules()->createMany([
            ['day_type' => 'weekday', 'start_hour' => 8, 'end_hour' => 16, 'price_per_hour' => 100000],
            ['day_type' => 'weekday', 'start_hour' => 16, 'end_hour' => 23, 'price_per_hour' => 130000],
            ['day_type' => 'weekend', 'start_hour' => 8, 'end_hour' => 23, 'price_per_hour' => 150000],
        ]);
        $this->admin = User::create(['name' => 'Admin', 'email' => 'admin@arenaku.test', 'password' => Hash::make('password')]);
        $this->weekday = CarbonImmutable::now('Asia/Jakarta')->next(CarbonImmutable::MONDAY)->startOfDay();
    }

    private function scheduleUrl(): string
    {
        return '/api/schedule?field_id='.$this->field->id.'&start_date='.$this->weekday->toDateString().'&days=7';
    }

    private function slotStatus(array $days, string $date, int $hour): ?string
    {
        foreach ($days as $day) {
            if ($day['date'] !== $date) {
                continue;
            }
            foreach ($day['slots'] as $slot) {
                if ($slot['hour'] === $hour) {
                    return $slot['status'];
                }
            }
        }
        return null;
    }

    private function slotPrice(array $days, string $date, int $hour): ?int
    {
        foreach ($days as $day) {
            if ($day['date'] !== $date) {
                continue;
            }
            foreach ($day['slots'] as $slot) {
                if ($slot['hour'] === $hour) {
                    return $slot['price'];
                }
            }
        }
        return null;
    }

    public function test_grid_jadwal_tujuh_hari_di_bawah_ambang_query(): void
    {
        Cache::flush();
        $queries = 0;
        DB::listen(function () use (&$queries) {
            $queries++;
        });

        $response = $this->getJson($this->scheduleUrl());

        $response->assertOk();
        $this->assertCount(7, $response->json('days'));
        // Audit mengukur 139 query sebelum perbaikan; ambang 15 mengunci regresi N+1.
        $this->assertLessThan(15, $queries, "Grid jadwal memakai {$queries} query, melebihi ambang 15.");
    }

    public function test_cache_jadwal_batal_segera_setelah_booking_baru(): void
    {
        $date = $this->weekday->toDateString();

        $before = $this->getJson($this->scheduleUrl())->assertOk()->json('days');
        $this->assertSame('available', $this->slotStatus($before, $date, 19));

        $this->postJson('/api/bookings', [
            'field_id' => $this->field->id,
            'customer_name' => 'Rudi Hartono',
            'customer_wa' => '081211111111',
            'date' => $date,
            'start_hour' => 19,
            'end_hour' => 21,
        ])->assertCreated();

        // Tanpa menunggu TTL 45 detik: invalidasi versi harus membuat grid segar.
        $after = $this->getJson($this->scheduleUrl())->assertOk()->json('days');
        $this->assertSame('hold', $this->slotStatus($after, $date, 19));
        $this->assertSame('hold', $this->slotStatus($after, $date, 20));
    }

    public function test_perubahan_tarif_langsung_tercermin_di_jadwal(): void
    {
        $date = $this->weekday->toDateString();
        $before = $this->getJson($this->scheduleUrl())->assertOk()->json('days');
        $this->assertSame(130000, $this->slotPrice($before, $date, 19));

        $rule = $this->field->priceRules()->where('day_type', 'weekday')->where('start_hour', 16)->firstOrFail();
        $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/admin/price-rules/{$rule->id}", ['price_per_hour' => 145000])
            ->assertOk();

        $after = $this->getJson($this->scheduleUrl())->assertOk()->json('days');
        $this->assertSame(145000, $this->slotPrice($after, $date, 19));
    }

    public function test_jadwal_mendukung_etag_dan_304(): void
    {
        $response = $this->getJson($this->scheduleUrl())->assertOk();
        $etag = $response->headers->get('ETag');
        $this->assertNotEmpty($etag);
        $this->assertStringContainsString('public', (string) $response->headers->get('Cache-Control'));

        $this->withHeaders(['If-None-Match' => $etag])
            ->getJson($this->scheduleUrl())
            ->assertStatus(304);
    }
}
