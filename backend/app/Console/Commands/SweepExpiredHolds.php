<?php
namespace App\Console\Commands;
use App\Services\BookingService;
use Illuminate\Console\Command;
/** Melepas booking hold yang melewati batas waktu pembayaran DP. */
class SweepExpiredHolds extends Command
{
    protected $signature = 'bookings:sweep-expired';
    protected $description = 'Lepas hold booking yang kedaluwarsa agar slot kembali kosong';
    public function handle(BookingService $bookings): int
    {
        $count = $bookings->sweepExpiredHolds();
        $this->info("{$count} hold kedaluwarsa dilepas.");
        return self::SUCCESS;
    }
}
