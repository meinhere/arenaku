<?php

namespace Tests\Feature;

use App\Models\Field;
use App\Models\Venue;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Endpoint bootstrap: satu respons berisi venue, daftar lapangan, dan
 * grid jadwal 7 hari lapangan pertama, menggantikan waterfall
 * /venue lalu /schedule di muatan awal halaman publik.
 */
class BootstrapTest extends TestCase
{
    use RefreshDatabase;

    private Venue $venue;
    private Field $fieldA;
    private Field $fieldB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->venue = Venue::create([
            'name' => 'ArenaKu Futsal', 'slug' => 'arenaku', 'whatsapp_admin' => '6281200000000',
            'dp_percent' => 50, 'hold_minutes' => 60, 'timezone' => 'Asia/Jakarta',
        ]);
        $this->fieldA = $this->makeField('Futsal A');
        $this->fieldB = $this->makeField('Futsal B');
    }

    private function makeField(string $name): Field
    {
        $field = Field::create(['venue_id' => $this->venue->id, 'name' => $name, 'is_active' => true]);
        for ($d = 0; $d < 7; $d++) {
            $field->operatingHours()->create(['day_of_week' => $d, 'open_hour' => 8, 'close_hour' => 23]);
        }
        $field->priceRules()->createMany([
            ['day_type' => 'weekday', 'start_hour' => 8, 'end_hour' => 16, 'price_per_hour' => 100000],
            ['day_type' => 'weekday', 'start_hour' => 16, 'end_hour' => 23, 'price_per_hour' => 130000],
            ['day_type' => 'weekend', 'start_hour' => 8, 'end_hour' => 23, 'price_per_hour' => 150000],
        ]);

        return $field;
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

    public function test_bootstrap_returns_venue_fields_and_first_field_schedule(): void
    {
        $res = $this->getJson('/api/bootstrap')->assertOk();

        $res->assertJsonPath('venue.name', 'ArenaKu Futsal');
        $res->assertJsonCount(2, 'fields');
        $res->assertJsonPath('schedule.field.id', $this->fieldA->id);
        $res->assertJsonCount(7, 'schedule.days');

        $today = CarbonImmutable::now('Asia/Jakarta')->toDateString();
        $res->assertJsonPath('schedule.days.0.date', $today);
        $this->assertNotNull($this->slotStatus($res->json('schedule.days'), $today, 19));
    }

    public function test_bootstrap_schedule_matches_schedule_endpoint(): void
    {
        $today = CarbonImmutable::now('Asia/Jakarta')->toDateString();
        $bootstrapDays = $this->getJson('/api/bootstrap')->assertOk()->json('schedule.days');
        $scheduleDays = $this->getJson("/api/schedule?field_id={$this->fieldA->id}&start_date={$today}&days=7")
            ->assertOk()->json('days');

        $this->assertSame($scheduleDays, $bootstrapDays);
    }

    public function test_bootstrap_supports_etag_revalidation(): void
    {
        $res = $this->getJson('/api/bootstrap')->assertOk();
        $etag = $res->headers->get('ETag');
        $this->assertNotEmpty($etag);
        $this->assertStringContainsString('max-age=30', $res->headers->get('Cache-Control'));

        $this->withHeaders(['If-None-Match' => $etag])
            ->getJson('/api/bootstrap')
            ->assertStatus(304);
    }

    public function test_bootstrap_reflects_new_booking(): void
    {
        $tomorrow = CarbonImmutable::now('Asia/Jakarta')->addDay()->toDateString();

        $this->postJson('/api/bookings', [
            'field_id' => $this->fieldA->id,
            'customer_name' => 'Rizky Pratama',
            'customer_wa' => '081234567890',
            'date' => $tomorrow,
            'start_hour' => 19,
            'end_hour' => 20,
        ])->assertCreated();

        $days = $this->getJson('/api/bootstrap')->assertOk()->json('schedule.days');
        $this->assertSame('hold', $this->slotStatus($days, $tomorrow, 19));
    }

    public function test_venue_endpoint_still_works(): void
    {
        $this->getJson('/api/venue')
            ->assertOk()
            ->assertJsonPath('venue.name', 'ArenaKu Futsal')
            ->assertJsonCount(2, 'fields');
    }
}
