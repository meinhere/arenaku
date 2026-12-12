<?php

namespace App\Console\Commands;

use App\Models\Venue;
use Database\Seeders\DemoSeeder;
use Illuminate\Console\Command;

/**
 * Pasang data demo HANYA bila database masih kosong.
 *
 * Dipakai entrypoint container saat SEED_DEMO=true (hosting gratis tanpa
 * shell, mis. Render free): deploy pertama mengisi data demo, deploy
 * berikutnya tidak menimpa apa pun karena venue sudah ada. Setelah demo
 * terpasang, set SEED_DEMO=false di dashboard hosting.
 *
 * Penjaga produksi DemoSeeder tetap berlaku: di APP_ENV=production
 * ADMIN_PASSWORD wajib kuat.
 */
class SeedDemoIfEmpty extends Command
{
    protected $signature = 'arenaku:seed-demo-if-empty';

    protected $description = 'Jalankan DemoSeeder hanya bila belum ada venue (untuk deploy pertama)';

    public function handle(): int
    {
        if (Venue::query()->exists()) {
            $this->info('Data sudah ada; seed demo dilewati.');

            return self::SUCCESS;
        }

        $this->call(DemoSeeder::class);
        $this->info('Data demo terpasang.');

        return self::SUCCESS;
    }
}
