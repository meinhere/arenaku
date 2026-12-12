<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Field;
use App\Models\User;
use App\Models\Venue;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Test hardening keamanan: rate limiting, kode booking anti-enumerasi,
 * cookie httpOnly + CSRF header, header keamanan, CORS, dan penjaga produksi.
 */
class SecurityTest extends TestCase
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
            ['day_type' => 'weekday', 'start_hour' => 8, 'end_hour' => 23, 'price_per_hour' => 100000],
            ['day_type' => 'weekend', 'start_hour' => 8, 'end_hour' => 23, 'price_per_hour' => 150000],
        ]);
        $this->admin = User::create(['name' => 'Admin', 'email' => 'admin@arenaku.test', 'password' => Hash::make('password')]);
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

    private function loginCookieValue(): string
    {
        $login = $this->postJson('/api/admin/login', ['email' => 'admin@arenaku.test', 'password' => 'password'])->assertOk();
        $cookie = collect($login->headers->getCookies())->firstWhere(fn ($c) => $c->getName() === 'arenaku_token');
        $this->assertNotNull($cookie, 'Cookie token tidak diterbitkan saat login.');
        return $cookie->getValue();
    }

    public function test_login_lockout_setelah_lima_kegagalan(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/admin/login', ['email' => 'admin@arenaku.test', 'password' => 'salah'])->assertUnauthorized();
        }
        // Percobaan ke-6 dikunci, bahkan dengan kata sandi yang benar.
        $this->postJson('/api/admin/login', ['email' => 'admin@arenaku.test', 'password' => 'salah'])
            ->assertStatus(429)->assertJsonStructure(['message', 'retry_after']);
        $this->postJson('/api/admin/login', ['email' => 'admin@arenaku.test', 'password' => 'password'])
            ->assertStatus(429);
        // Email lain dari IP yang sama tidak ikut terkunci (kunci per email+IP).
        $this->postJson('/api/admin/login', ['email' => 'oranglain@arenaku.test', 'password' => 'salah'])
            ->assertUnauthorized();
    }

    public function test_booking_publik_dibatasi_per_ip(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/bookings', $this->payload([
                'customer_wa' => '0812000000'.str_pad((string) $i, 2, '0', STR_PAD_LEFT),
                'start_hour' => 8 + $i, 'end_hour' => 9 + $i,
            ]))->assertCreated();
        }
        $this->postJson('/api/bookings', $this->payload([
            'customer_wa' => '081299999999', 'start_hour' => 18, 'end_hour' => 19,
        ]))->assertStatus(429);
    }

    public function test_booking_spam_per_wa_ditolak(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/bookings', $this->payload([
                'start_hour' => 8 + $i, 'end_hour' => 9 + $i,
            ]))->assertCreated();
        }
        // Booking hold ke-6 dari nomor yang sama ditolak.
        $this->postJson('/api/bookings', $this->payload(['start_hour' => 13, 'end_hour' => 14]))
            ->assertUnprocessable()
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'menunggu DP'));
        // Nomor lain tetap bisa booking.
        $this->postJson('/api/bookings', $this->payload([
            'customer_wa' => '081222222222', 'start_hour' => 13, 'end_hour' => 14,
        ]))->assertCreated();
    }

    public function test_format_kode_booking_baru_dan_unik(): void
    {
        $codes = [];
        for ($i = 0; $i < 3; $i++) {
            $codes[] = $this->postJson('/api/bookings', $this->payload([
                'customer_wa' => '08123333000'.$i, 'start_hour' => 8 + $i, 'end_hour' => 9 + $i,
            ]))->assertCreated()->json('booking.code');
        }
        foreach ($codes as $code) {
            $this->assertMatchesRegularExpression('/^ARK-\d{8}-[ABCDEFGHJKMNPQRSTUVWXYZ23456789]{8}$/', $code);
        }
        $this->assertSame(3, count(array_unique($codes)));
    }

    public function test_cek_booking_tidak_membocorkan_wa_lengkap(): void
    {
        $code = $this->postJson('/api/bookings', $this->payload())->assertCreated()->json('booking.code');
        $response = $this->getJson('/api/bookings/'.$code)->assertOk()
            ->assertJsonPath('booking.customer.phone_wa_masked', '62812*****111')
            ->assertJsonPath('booking.outstanding_amount', 200000)
            ->assertJsonPath('booking.status', 'hold');
        $this->assertStringNotContainsString('6281211111111', $response->getContent());
        $this->assertArrayNotHasKey('phone_wa', $response->json('booking.customer'));
        $this->assertArrayNotHasKey('note', $response->json('booking'));
    }

    public function test_cek_booking_dibatasi_anti_enumerasi(): void
    {
        $code = $this->postJson('/api/bookings', $this->payload())->assertCreated()->json('booking.code');
        for ($i = 0; $i < 20; $i++) {
            $this->getJson('/api/bookings/'.$code)->assertOk();
        }
        $this->getJson('/api/bookings/'.$code)->assertStatus(429);
    }

    public function test_alur_cookie_login_admin_logout_token_ditolak(): void
    {
        $login = $this->postJson('/api/admin/login', ['email' => 'admin@arenaku.test', 'password' => 'password'])->assertOk();
        $cookie = collect($login->headers->getCookies())->firstWhere(fn ($c) => $c->getName() === 'arenaku_token');
        $this->assertNotNull($cookie);
        $this->assertTrue($cookie->isHttpOnly(), 'Cookie token harus httpOnly.');
        $this->assertSame('lax', strtolower((string) $cookie->getSameSite()));
        $this->assertNull($login->json('token'), 'Token tidak boleh muncul di body JSON.');

        $value = $cookie->getValue();
        $this->withCredentials()->withUnencryptedCookies(['arenaku_token' => $value])
            ->getJson('/api/admin/me')->assertOk()->assertJsonPath('user.email', 'admin@arenaku.test');

        $this->withCredentials()->withUnencryptedCookies(['arenaku_token' => $value])
            ->withHeader('X-Requested-With', 'XMLHttpRequest')
            ->postJson('/api/admin/logout')->assertOk();

        // Cookie/token lama tidak berlaku lagi setelah logout.
        // (forgetGuards: dalam satu proses test, guard meng-cache user antar-request;
        // di HTTP nyata setiap request adalah proses baru. Bukti nyata juga diuji via curl.)
        $this->app['auth']->forgetGuards();
        $this->withCredentials()->withUnencryptedCookies(['arenaku_token' => $value])
            ->getJson('/api/admin/me')->assertUnauthorized();
        $this->assertSame(0, $this->admin->tokens()->count());
    }

    public function test_endpoint_admin_tanpa_auth_menjawab_401_bukan_500(): void
    {
        // Tanpa header Accept: application/json pun harus 401 JSON, bukan 500
        // (middleware auth tidak boleh redirect ke route login yang tidak ada).
        $this->get('/api/admin/me')->assertUnauthorized();
        $this->get('/api/admin/bookings')->assertUnauthorized();
    }

    public function test_token_kedaluwarsa_ditolak(): void
    {
        $expired = $this->admin->createToken('admin', ['*'], now()->subMinute())->plainTextToken;
        $this->withCredentials()->withUnencryptedCookies(['arenaku_token' => $expired])
            ->getJson('/api/admin/me')->assertUnauthorized();
    }

    public function test_mutasi_cookie_tanpa_header_csrf_ditolak(): void
    {
        $this->postJson('/api/bookings', $this->payload())->assertCreated();
        $booking = Booking::first();
        $value = $this->loginCookieValue();

        // Tanpa header X-Requested-With: ditolak 403 (perlindungan CSRF).
        $this->withCredentials()->withUnencryptedCookies(['arenaku_token' => $value])
            ->postJson("/api/admin/bookings/{$booking->id}/confirm-dp")->assertForbidden();
        $this->assertSame('hold', $booking->fresh()->status);

        // Dengan header: berhasil.
        $this->withCredentials()->withUnencryptedCookies(['arenaku_token' => $value])
            ->withHeader('X-Requested-With', 'XMLHttpRequest')
            ->postJson("/api/admin/bookings/{$booking->id}/confirm-dp")->assertOk()
            ->assertJsonPath('booking.status', 'confirmed');
    }

    public function test_header_keamanan_pada_respons_api(): void
    {
        $this->getJson('/api/venue')->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'")
            ->assertHeaderMissing('Strict-Transport-Security');

        // HSTS hanya saat HTTPS.
        $this->call('GET', 'https://localhost/api/venue')
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');

        // Respons admin tidak boleh di-cache.
        Sanctum::actingAs($this->admin);
        $adminResponse = $this->getJson('/api/admin/me')->assertOk();
        $this->assertStringContainsString('no-store', (string) $adminResponse->headers->get('Cache-Control'));
    }

    public function test_cors_hanya_origin_resmi(): void
    {
        $evil = $this->withHeaders(['Origin' => 'https://situs-jahat.example'])->getJson('/api/venue')->assertOk();
        $this->assertNotSame('https://situs-jahat.example', $evil->headers->get('Access-Control-Allow-Origin'));

        $allowed = $this->withHeaders(['Origin' => 'http://localhost:5173'])->getJson('/api/venue')->assertOk();
        $allowed->assertHeader('Access-Control-Allow-Origin', 'http://localhost:5173')
            ->assertHeader('Access-Control-Allow-Credentials', 'true');
    }

    public function test_admin_dibatasi_120_per_menit(): void
    {
        Sanctum::actingAs($this->admin);
        for ($i = 0; $i < 120; $i++) {
            $this->getJson('/api/admin/me')->assertOk();
        }
        $this->getJson('/api/admin/me')->assertStatus(429);
    }

    public function test_seeder_demo_ditolak_di_produksi_tanpa_password_kuat(): void
    {
        // Kosongkan data setUp agar seeder bisa berjalan dari nol (urut anak -> induk).
        foreach (['booking_slots', 'payments', 'bookings', 'member_schedules', 'members', 'slot_blocks', 'price_rules', 'operating_hours', 'fields', 'customers', 'settings', 'audit_logs', 'venues', 'users'] as $table) {
            \Illuminate\Support\Facades\DB::table($table)->delete();
        }

        $this->app->detectEnvironment(fn () => 'production');
        $_ENV['ADMIN_PASSWORD'] = $_SERVER['ADMIN_PASSWORD'] = 'password';
        try {
            (new DemoSeeder)->run();
            $this->fail('DemoSeeder seharusnya menolak password default di produksi.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('ADMIN_PASSWORD', $e->getMessage());
        }

        $_ENV['ADMIN_PASSWORD'] = $_SERVER['ADMIN_PASSWORD'] = 'KataSandiKuat123!';
        (new DemoSeeder)->run();
        $admin = User::where('email', 'admin@arenaku.test')->firstOrFail();
        $this->assertTrue(Hash::check('KataSandiKuat123!', $admin->password));
        $this->assertFalse(Hash::check('password', $admin->password));

        unset($_ENV['ADMIN_PASSWORD'], $_SERVER['ADMIN_PASSWORD']);
    }

    public function test_login_email_tidak_terdaftar_pesan_sama_dengan_password_salah(): void
    {
        // Pesan generik yang sama + bcrypt dummy di controller mencegah
        // enumerasi email admin terdaftar (isi pesan maupun waktu respons).
        $emailSalah = $this->postJson('/api/admin/login', [
            'email' => 'tidak-terdaftar@arenaku.test', 'password' => 'apapun',
        ])->assertStatus(401);
        $passwordSalah = $this->postJson('/api/admin/login', [
            'email' => 'admin@arenaku.test', 'password' => 'salah',
        ])->assertStatus(401);

        $this->assertSame($emailSalah->json('message'), $passwordSalah->json('message'));
    }

    public function test_pesan_validasi_berbahasa_indonesia(): void
    {
        $respons = $this->postJson('/api/bookings', [
            'field_id' => 1,
            'date' => now()->addDay()->toDateString(),
            'start_hour' => 10,
            'end_hour' => 10,
            'customer_name' => 'Uji',
            // customer_wa sengaja tidak dikirim
        ])->assertStatus(422);

        $respons->assertJsonPath('errors.customer_wa.0', 'Nomor WhatsApp wajib diisi.');
        $this->assertStringContainsString('Jam selesai', $respons->json('errors.end_hour.0'));
        $this->assertStringNotContainsString('field is required', $respons->getContent());
    }
}
