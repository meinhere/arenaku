<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingSlot;
use App\Models\Customer;
use App\Models\Field;
use App\Models\Member;
use App\Models\User;
use App\Models\Venue;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class BookingTest extends TestCase
{
    use RefreshDatabase;

    private Venue $venue;
    private Field $field;
    private User $admin;
    private CarbonImmutable $weekday; // Senin terdekat di masa depan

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
        // Senin minggu depan: pasti weekday dan di masa depan
        $this->weekday = CarbonImmutable::now('Asia/Jakarta')->next(CarbonImmutable::MONDAY)->startOfDay();
    }

    private function payload(array $override = []): array
    {
        return array_merge([
            'field_id' => $this->field->id,
            'customer_name' => 'Rudi Hartono',
            'customer_wa' => '081211111111',
            'date' => $this->weekday->toDateString(),
            'start_hour' => 19,
            'end_hour' => 21,
        ], $override);
    }

    public function test_booking_sukses_menghitung_tarif_malam_weekday_dua_jam(): void
    {
        $response = $this->postJson('/api/bookings', $this->payload());
        $response->assertCreated()
            ->assertJsonPath('booking.total_amount', 260000) // 2 jam x 130rb (malam weekday)
            ->assertJsonPath('booking.dp_amount', 130000)
            ->assertJsonPath('booking.status', 'hold');
        $this->assertDatabaseCount('booking_slots', 2);
        $this->assertStringStartsWith('https://wa.me/6281200000000', $response->json('whatsapp_url'));
    }

    public function test_booking_bentrok_ditolak_409(): void
    {
        $this->postJson('/api/bookings', $this->payload())->assertCreated();
        $this->postJson('/api/bookings', $this->payload(['customer_wa' => '081222222222']))
            ->assertStatus(409);
    }

    public function test_constraint_database_menolak_slot_ganda(): void
    {
        $this->postJson('/api/bookings', $this->payload())->assertCreated();
        $booking = Booking::first();
        $this->expectException(QueryException::class);
        BookingSlot::create([
            'booking_id' => $booking->id, 'field_id' => $this->field->id,
            'date' => $this->weekday->toDateString(), 'hour_start' => 19, 'active' => true,
            'slot_key' => BookingSlot::keyFor($this->field->id, $this->weekday->toDateString(), 19),
        ]);
    }

    public function test_hold_kedaluwarsa_melepas_slot(): void
    {
        $this->postJson('/api/bookings', $this->payload())->assertCreated();
        Booking::first()->update(['hold_expires_at' => now()->subMinute()]);
        $this->artisan('bookings:sweep-expired')->assertSuccessful();
        $this->assertSame('expired', Booking::first()->status);
        // Slot yang sama kini bisa dipesan lagi
        $this->postJson('/api/bookings', $this->payload(['customer_wa' => '081222222222']))->assertCreated();
    }

    public function test_validasi_wa_dan_jam_selesai(): void
    {
        $this->postJson('/api/bookings', $this->payload(['customer_wa' => '123']))->assertUnprocessable();
        $this->postJson('/api/bookings', $this->payload(['start_hour' => 21, 'end_hour' => 19]))->assertUnprocessable();
        $this->postJson('/api/bookings', $this->payload(['start_hour' => 20, 'end_hour' => 20]))->assertUnprocessable();
    }

    public function test_kode_booking_unik(): void
    {
        $a = $this->postJson('/api/bookings', $this->payload())->json('booking.code');
        $b = $this->postJson('/api/bookings', $this->payload(['customer_wa' => '081222222222', 'start_hour' => 16, 'end_hour' => 17]))->json('booking.code');
        $this->assertNotSame($a, $b);
        $this->getJson('/api/bookings/'.$a)->assertOk()->assertJsonPath('booking.code', $a);
    }

    public function test_konfirmasi_dp_idempoten_dan_pembayaran_tidak_melebihi_tagihan(): void
    {
        $this->postJson('/api/bookings', $this->payload())->assertCreated();
        $booking = Booking::first();
        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/admin/bookings/{$booking->id}/confirm-dp")->assertOk()
            ->assertJsonPath('booking.status', 'confirmed')
            ->assertJsonPath('booking.paid_amount', 130000);
        // Klik dua kali tidak menggandakan pembayaran
        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/admin/bookings/{$booking->id}/confirm-dp")->assertOk()
            ->assertJsonPath('booking.paid_amount', 130000);
        // Pelunasan melebihi tagihan ditolak
        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/admin/bookings/{$booking->id}/payments", ['kind' => 'settlement', 'amount' => 200000])
            ->assertUnprocessable();
        // Pelunasan pas diterima
        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/admin/bookings/{$booking->id}/payments", ['kind' => 'settlement', 'amount' => 130000])
            ->assertOk()->assertJsonPath('booking.outstanding_amount', 0);
    }

    public function test_dp_tidak_melebihi_total_dan_snapshot_harga(): void
    {
        $this->postJson('/api/bookings', $this->payload())->assertCreated();
        $booking = Booking::first();
        $this->assertLessThanOrEqual($booking->total_amount, $booking->dp_amount);
        // Ubah tarif setelah booking: total booking lama tidak berubah
        $this->field->priceRules()->where('day_type', 'weekday')->where('start_hour', 16)->update(['price_per_hour' => 200000]);
        $this->assertSame(260000, $booking->fresh()->total_amount);
    }

    public function test_jadwal_member_mengunci_slot_publik_dan_member_baru_bentrok_ditolak(): void
    {
        $customer = Customer::create(['venue_id' => $this->venue->id, 'name' => 'Andi', 'phone_wa' => '6281277777777']);
        $member = Member::create([
            'venue_id' => $this->venue->id, 'customer_id' => $customer->id, 'team_name' => 'Garuda FC',
            'active_from' => $this->weekday->subMonth()->toDateString(), 'active_until' => $this->weekday->addMonth()->toDateString(),
        ]);
        $member->schedules()->create([
            'field_id' => $this->field->id, 'day_of_week' => CarbonImmutable::MONDAY,
            'start_hour' => 19, 'end_hour' => 21,
            'valid_from' => $this->weekday->subMonth()->toDateString(), 'valid_until' => $this->weekday->addMonth()->toDateString(),
        ]);
        // Booking publik pada jam member ditolak
        $this->postJson('/api/bookings', $this->payload())->assertStatus(409);
        // Grid menampilkan status member
        $schedule = $this->getJson('/api/schedule?field_id='.$this->field->id.'&start_date='.$this->weekday->toDateString())->assertOk()->json();
        $slot19 = collect($schedule['days'][0]['slots'])->firstWhere('hour', 19);
        $this->assertSame('member', $slot19['status']);
        // Member baru dengan jadwal bentrok ditolak
        $this->actingAs($this->admin, 'sanctum')->postJson('/api/admin/members', [
            'team_name' => 'Tim Lain', 'customer_name' => 'Budi', 'customer_wa' => '081299999999',
            'active_from' => $this->weekday->toDateString(), 'active_until' => $this->weekday->addMonth()->toDateString(),
            'schedule' => ['field_id' => $this->field->id, 'day_of_week' => CarbonImmutable::MONDAY, 'start_hour' => 20, 'end_hour' => 22],
        ])->assertUnprocessable();
    }

    public function test_pembatalan_membebaskan_slot_dan_audit_log_tercatat(): void
    {
        $this->postJson('/api/bookings', $this->payload())->assertCreated();
        $booking = Booking::first();
        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/admin/bookings/{$booking->id}/cancel")->assertOk()
            ->assertJsonPath('booking.status', 'cancelled');
        $this->postJson('/api/bookings', $this->payload(['customer_wa' => '081222222222']))->assertCreated();
        $this->assertDatabaseHas('audit_logs', ['action' => 'booking.cancelled', 'entity_id' => $booking->id]);
    }

    public function test_login_admin_dan_endpoint_terproteksi(): void
    {
        $this->getJson('/api/admin/bookings')->assertUnauthorized();
        // Login menerbitkan token sebagai cookie httpOnly, bukan di body JSON.
        $login = $this->postJson('/api/admin/login', ['email' => 'admin@arenaku.test', 'password' => 'password'])
            ->assertOk()->assertJsonPath('user.email', 'admin@arenaku.test');
        $this->assertNull($login->json('token'));
        $cookie = collect($login->headers->getCookies())->firstWhere(fn ($c) => $c->getName() === 'arenaku_token');
        $this->assertNotNull($cookie);
        $this->assertTrue($cookie->isHttpOnly());
        // Cookie tersebut memberi akses ke endpoint admin.
        $this->withCredentials()->withUnencryptedCookies(['arenaku_token' => $cookie->getValue()])
            ->getJson('/api/admin/bookings')->assertOk();
        $this->postJson('/api/admin/login', ['email' => 'admin@arenaku.test', 'password' => 'salah'])->assertUnauthorized();
    }

    public function test_update_member_mengubah_jadwal_dan_bentrok_dengan_member_lain_ditolak(): void
    {
        $admin = $this->actingAs($this->admin, 'sanctum');
        $base = [
            'active_from' => $this->weekday->toDateString(),
            'active_until' => $this->weekday->addMonth()->toDateString(),
        ];
        $memberA = $admin->postJson('/api/admin/members', $base + [
            'team_name' => 'Garuda FC', 'customer_name' => 'Andi', 'customer_wa' => '081277777777',
            'schedule' => ['field_id' => $this->field->id, 'day_of_week' => CarbonImmutable::MONDAY, 'start_hour' => 19, 'end_hour' => 21],
        ])->assertCreated()->json('member');
        $memberB = $admin->postJson('/api/admin/members', $base + [
            'team_name' => 'Rajawali FC', 'customer_name' => 'Budi', 'customer_wa' => '081288888888',
            'schedule' => ['field_id' => $this->field->id, 'day_of_week' => CarbonImmutable::TUESDAY, 'start_hour' => 19, 'end_hour' => 21],
        ])->assertCreated()->json('member');
        // Memindahkan jadwal A ke Selasa 20–22 bentrok dengan B → ditolak, jadwal A tidak berubah
        $admin->putJson("/api/admin/members/{$memberA['id']}", [
            'schedule' => ['field_id' => $this->field->id, 'day_of_week' => CarbonImmutable::TUESDAY, 'start_hour' => 20, 'end_hour' => 22],
        ])->assertUnprocessable()->assertJsonValidationErrors('schedule');
        $this->assertDatabaseHas('member_schedules', ['member_id' => $memberA['id'], 'day_of_week' => CarbonImmutable::MONDAY, 'start_hour' => 19]);
        // Update sah: ganti nama tim, paket, dan jam Senin 17–19
        $admin->putJson("/api/admin/members/{$memberA['id']}", [
            'team_name' => 'Garuda United', 'tier' => 'Pro',
            'schedule' => ['field_id' => $this->field->id, 'day_of_week' => CarbonImmutable::MONDAY, 'start_hour' => 17, 'end_hour' => 19],
        ])->assertOk()->assertJsonPath('member.team_name', 'Garuda United')
            ->assertJsonPath('member.schedules.0.start_hour', 17);
        // Slot Senin 19 kini bebas untuk booking publik
        $this->postJson('/api/bookings', $this->payload())->assertCreated();
        $this->assertDatabaseHas('audit_logs', ['action' => 'member.updated', 'entity_id' => $memberA['id']]);
    }

    public function test_admin_mengelola_tarif_dan_pengaturan_venue(): void
    {
        $admin = $this->actingAs($this->admin, 'sanctum');
        // Ubah tarif malam weekday 130rb -> 145rb: booking 2 jam menjadi Rp290.000
        $night = $this->field->priceRules()->where('day_type', 'weekday')->where('start_hour', 16)->first();
        $admin->putJson("/api/admin/price-rules/{$night->id}", ['price_per_hour' => 145000])
            ->assertOk()->assertJsonPath('price_rule.price_per_hour', 145000);
        // Tambah lalu hapus aturan tarif baru
        $newId = $admin->postJson("/api/admin/fields/{$this->field->id}/price-rules", [
            'day_type' => 'weekend', 'start_hour' => 5, 'end_hour' => 8, 'price_per_hour' => 90000,
        ])->assertCreated()->json('price_rule.id');
        $admin->deleteJson("/api/admin/price-rules/{$newId}")->assertOk();
        $this->assertDatabaseMissing('price_rules', ['id' => $newId]);
        // Pengaturan: DP 30%, hold 45 menit, WA admin baru
        $admin->putJson('/api/admin/settings', [
            'dp_percent' => 30, 'hold_minutes' => 45, 'whatsapp_admin' => '0813-9999-8888',
        ])->assertOk()->assertJsonPath('settings.dp_percent', 30)
            ->assertJsonPath('settings.whatsapp_admin', '6281399998888');
        // Booking publik memakai tarif & pengaturan baru
        $resp = $this->postJson('/api/bookings', $this->payload())->assertCreated();
        $resp->assertJsonPath('booking.total_amount', 290000)
            ->assertJsonPath('booking.dp_amount', 87000);
        $this->assertStringStartsWith('https://wa.me/6281399998888', $resp->json('whatsapp_url'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'price_rule.updated', 'entity_id' => $night->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'settings.updated', 'entity_id' => $this->venue->id]);
    }

    public function test_blokir_maintenance_menolak_booking(): void
    {
        $this->actingAs($this->admin, 'sanctum')->postJson('/api/admin/slot-blocks', [
            'field_id' => $this->field->id, 'date' => $this->weekday->toDateString(),
            'start_hour' => 19, 'end_hour' => 21, 'reason' => 'maintenance',
        ])->assertCreated();
        $this->postJson('/api/bookings', $this->payload())->assertStatus(409);
    }
}
