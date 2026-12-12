<?php

namespace Tests\Feature;

use App\Exceptions\DatabaseBusyException;
use App\Exceptions\SlotConflictException;
use App\Models\Booking;
use App\Models\BookingSlot;
use App\Models\Field;
use App\Models\Venue;
use App\Services\BookingService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PDO;
use Tests\TestCase;

/**
 * Test konkurensi sungguhan terhadap database FILE (bukan :memory:),
 * karena balapan antar-proses dan lock antar-koneksi tidak bisa
 * disimulasikan dalam satu koneksi in-memory.
 *
 * Mengunci bukti audit 12 Des 2026: balapan 24 request → tepat 1 sukses.
 * Di sini balapan dijalankan sebagai test regresi permanen:
 * N proses anak (pcntl_fork) menembak slot yang sama bersamaan dan
 * tepat satu yang boleh menang; sisanya 409 (konflik) atau 503 (sibuk),
 * tidak pernah 500 dan tidak pernah dua booking aktif.
 */
class ConcurrencyTest extends TestCase
{
    private string $dbFile;
    private Venue $venue;
    private Field $field;
    private CarbonImmutable $weekday;

    protected function setUp(): void
    {
        parent::setUp();

        $base = tempnam(sys_get_temp_dir(), 'arenaku-race-');
        $this->dbFile = $base.'.sqlite';
        rename($base, $this->dbFile);

        config([
            'database.connections.race' => [
                'driver' => 'sqlite',
                'database' => $this->dbFile,
                'prefix' => '',
                'foreign_key_constraints' => true,
                'busy_timeout' => 5000,
                'journal_mode' => 'WAL',
                'synchronous' => 'NORMAL',
                'transaction_mode' => 'IMMEDIATE',
            ],
            'database.default' => 'race',
        ]);
        DB::purge('race');
        DB::setDefaultConnection('race');

        Artisan::call('migrate:fresh', ['--database' => 'race', '--force' => true]);

        $this->venue = Venue::create([
            'name' => 'ArenaKu Futsal', 'slug' => 'arenaku', 'whatsapp_admin' => '6281200000000',
            'dp_percent' => 50, 'hold_minutes' => 60, 'timezone' => 'Asia/Jakarta',
        ]);
        $this->field = Field::create(['venue_id' => $this->venue->id, 'name' => 'Futsal A', 'is_active' => true]);
        for ($d = 0; $d < 7; $d++) {
            $this->field->operatingHours()->create(['day_of_week' => $d, 'open_hour' => 8, 'close_hour' => 23]);
        }
        $this->field->priceRules()->createMany([
            ['day_type' => 'weekday', 'start_hour' => 8, 'end_hour' => 23, 'price_per_hour' => 130000],
            ['day_type' => 'weekend', 'start_hour' => 8, 'end_hour' => 23, 'price_per_hour' => 150000],
        ]);
        $this->weekday = CarbonImmutable::now('Asia/Jakarta')->next(CarbonImmutable::MONDAY)->startOfDay();
    }

    protected function tearDown(): void
    {
        DB::disconnect('race');
        DB::setDefaultConnection('sqlite');
        foreach (glob($this->dbFile.'*') ?: [] as $file) {
            @unlink($file);
        }
        parent::tearDown();
    }

    public function test_balapan_booking_slot_sama_tepat_satu_pemenang(): void
    {
        if (! function_exists('pcntl_fork')) {
            $this->markTestSkipped('Ekstensi pcntl tidak tersedia; jalankan uji balapan HTTP paralel (lihat docs/ARCHITECTURE.md).');
        }

        $racers = 12;
        $dir = sys_get_temp_dir().'/arenaku-race-'.uniqid();
        mkdir($dir);
        $goFile = $dir.'/go';
        $date = $this->weekday->toDateString();
        $venueId = $this->venue->id;
        $fieldId = $this->field->id;

        $pids = [];
        for ($i = 0; $i < $racers; $i++) {
            $pid = pcntl_fork();
            $this->assertNotSame(-1, $pid, 'pcntl_fork gagal');
            if ($pid === 0) {
                // --- proses anak ---
                try {
                    // Koneksi database sendiri setelah fork (PDO tidak boleh dibagi).
                    DB::purge('race');
                    DB::reconnect('race');

                    // Tunggu aba-aba agar semua anak menembak bersamaan.
                    $deadline = microtime(true) + 10;
                    while (! file_exists($goFile) && microtime(true) < $deadline) {
                        usleep(1000);
                    }

                    $venue = Venue::findOrFail($venueId);
                    $field = Field::findOrFail($fieldId);
                    app(BookingService::class)->createBooking(
                        $venue, $field,
                        'Pembalap '.$i,
                        '0812000000'.str_pad((string) $i, 2, '0', STR_PAD_LEFT),
                        $date, 19, 20,
                    );
                    file_put_contents($dir.'/result-'.$i, '201');
                } catch (SlotConflictException) {
                    file_put_contents($dir.'/result-'.$i, '409');
                } catch (DatabaseBusyException) {
                    file_put_contents($dir.'/result-'.$i, '503');
                } catch (\Throwable $e) {
                    file_put_contents($dir.'/result-'.$i, '500:'.get_class($e).':'.$e->getMessage());
                }
                exit(0);
            }
            $pids[] = $pid;
        }

        touch($goFile);
        foreach ($pids as $pid) {
            pcntl_waitpid($pid, $status);
        }

        $results = [];
        for ($i = 0; $i < $racers; $i++) {
            $results[] = trim((string) @file_get_contents($dir.'/result-'.$i));
        }
        foreach (glob($dir.'/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($dir);

        $wins = array_filter($results, fn ($r) => $r === '201');
        $conflicts = array_filter($results, fn ($r) => $r === '409');
        $busy = array_filter($results, fn ($r) => $r === '503');
        $errors = array_filter($results, fn ($r) => ! in_array($r, ['201', '409', '503'], true));

        $this->assertCount(1, $wins, 'Tepat satu pemenang balapan. Hasil: '.implode(',', $results));
        $this->assertSame([], array_values($errors), 'Tidak boleh ada error 500 dalam balapan. Hasil: '.implode(',', $results));
        $this->assertSame($racers, count($wins) + count($conflicts) + count($busy));

        // Invariant database: tepat satu slot aktif dan satu booking aktif untuk jam itu.
        $this->assertSame(1, BookingSlot::where('field_id', $fieldId)->where('date', $date)->where('hour_start', 19)->where('active', true)->count());
        $this->assertSame(1, Booking::where('field_id', $fieldId)->where('date', $date)->where('start_hour', 19)->whereIn('status', ['hold', 'confirmed'])->count());
    }

    public function test_lock_contention_menghasilkan_503_bukan_500(): void
    {
        // busy_timeout pendek agar test cepat: lock yang bertahan lebih lama
        // dari timeout × retry harus menjadi 503 yang rapi.
        DB::unprepared('PRAGMA busy_timeout = 300');

        $locker = new PDO('sqlite:'.$this->dbFile);
        $locker->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $locker->exec('BEGIN IMMEDIATE');

        try {
            $this->postJson('/api/bookings', [
                'field_id' => $this->field->id,
                'customer_name' => 'Rudi Hartono',
                'customer_wa' => '081211111111',
                'date' => $this->weekday->toDateString(),
                'start_hour' => 19,
                'end_hour' => 20,
            ])->assertStatus(503)
                ->assertJsonPath('message', 'Sistem sedang sibuk memproses booking lain. Silakan coba lagi beberapa detik lagi.');
        } finally {
            $locker->exec('ROLLBACK');
            $locker = null;
        }

        // Lock lepas: booking yang sama langsung berhasil.
        $this->postJson('/api/bookings', [
            'field_id' => $this->field->id,
            'customer_name' => 'Rudi Hartono',
            'customer_wa' => '081211111111',
            'date' => $this->weekday->toDateString(),
            'start_hour' => 19,
            'end_hour' => 20,
        ])->assertCreated();
    }
}
