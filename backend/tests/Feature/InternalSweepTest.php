<?php

namespace Tests\Feature;

use App\Models\Booking;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Endpoint sweep untuk scheduler eksternal (GitHub Actions di hosting
 * gratis tanpa cron persisten): wajib rahasia, fail closed, dan benar-benar
 * melepas hold kedaluwarsa.
 */
class InternalSweepTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        config(['app.scheduler_secret' => 'rahasia-uji-sweep']);
    }

    public function test_sweep_tanpa_rahasia_ditolak(): void
    {
        $this->postJson('/api/internal/sweep-expired')->assertForbidden();
    }

    public function test_sweep_rahasia_salah_ditolak(): void
    {
        $this->postJson('/api/internal/sweep-expired', [], ['X-Scheduler-Secret' => 'salah'])
            ->assertForbidden();
    }

    public function test_sweep_rahasia_kosong_di_konfigurasi_menolak_semua(): void
    {
        config(['app.scheduler_secret' => '']);

        // Fail closed: bahkan header kosong pun tidak boleh lolos.
        $this->postJson('/api/internal/sweep-expired', [], ['X-Scheduler-Secret' => ''])
            ->assertForbidden();
    }

    public function test_sweep_dengan_rahasia_benar_melepas_hold_kedaluwarsa(): void
    {
        $hold = Booking::where('status', 'hold')->firstOrFail();
        $hold->update(['hold_expires_at' => now()->subMinute()]);

        $this->postJson('/api/internal/sweep-expired', [], ['X-Scheduler-Secret' => 'rahasia-uji-sweep'])
            ->assertOk()
            ->assertJsonPath('released', 1);

        $hold->refresh();
        $this->assertSame('expired', $hold->status);
        $this->assertSame(0, $hold->slots()->where('active', true)->count());
        $this->assertSame(0, $hold->slots()->whereNotNull('slot_key')->count());
    }

    public function test_seed_demo_if_empty_hanya_mengisi_sekali(): void
    {
        // setUp sudah mengisi data demo: command harus melewati seed kedua.
        $this->artisan('arenaku:seed-demo-if-empty')
            ->expectsOutputToContain('dilewati')
            ->assertExitCode(0);
        $this->assertSame(1, \App\Models\Venue::count());
    }
}
