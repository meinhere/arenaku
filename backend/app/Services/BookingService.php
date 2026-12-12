<?php

namespace App\Services;

use App\Exceptions\DatabaseBusyException;
use App\Exceptions\SlotConflictException;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\BookingSlot;
use App\Models\Customer;
use App\Models\Field;
use App\Models\Payment;
use App\Models\User;
use App\Models\Venue;
use Carbon\CarbonImmutable;
use Illuminate\Database\DeadlockException;
use Illuminate\Database\QueryException;
use PDOException;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Logika booking inti.
 *
 * Anti double-booking dua lapis:
 * 1) Pemeriksaan konflik di aplikasi (slot aktif, blokir maintenance, jadwal member).
 * 2) Constraint UNIQUE pada booking_slots.slot_key di database. Bila dua request
 *    bersamaan lolos pemeriksaan pertama, insert yang kalah gagal di database
 *    dan diterjemahkan menjadi SlotConflictException (HTTP 409), bukan error 500.
 */
class BookingService
{
    /** Jumlah percobaan transaksi saat database terkunci/deadlock. */
    private const TX_ATTEMPTS = 3;

    public function __construct(private PricingService $pricing, private ScheduleCache $scheduleCache) {}

    /**
     * Buat booking baru (hold untuk publik, confirmed untuk admin bila $confirmNow).
     *
     * @throws SlotConflictException|InvalidArgumentException
     */
    public function createBooking(
        Venue $venue,
        Field $field,
        string $customerName,
        string $customerWa,
        string $date,
        int $startHour,
        int $endHour,
        string $source = 'public',
        ?User $actor = null,
        bool $confirmNow = false,
        ?string $note = null,
    ): Booking {
        $bookingDate = CarbonImmutable::parse($date, $venue->timezone)->startOfDay();
        $this->assertValidWindow($venue, $field, $bookingDate, $startHour, $endHour);

        $wa = PhoneNumber::normalize($customerWa);
        if (! PhoneNumber::isValid($customerWa) || $wa === null) {
            throw new InvalidArgumentException('Nomor WhatsApp tidak valid. Gunakan nomor Indonesia, misalnya 0812xxxxxxx.');
        }

        $total = $this->pricing->totalFor($field, $bookingDate, $startHour, $endHour);
        $dp = $this->pricing->dpFor($total, (int) $venue->dp_percent);

        // Anti-spam: satu nomor WA tidak boleh menahan terlalu banyak slot sekaligus.
        if ($source === 'public') {
            $activeHolds = Booking::where('venue_id', $venue->id)
                ->where('status', 'hold')
                ->where('hold_expires_at', '>', now())
                ->whereHas('customer', fn ($q) => $q->where('phone_wa', $wa))
                ->count();
            if ($activeHolds >= self::MAX_ACTIVE_HOLDS_PER_WA) {
                throw new InvalidArgumentException(
                    'Nomor WhatsApp ini sudah memiliki '.self::MAX_ACTIVE_HOLDS_PER_WA.' booking yang menunggu DP. '
                    .'Selesaikan atau batalkan salah satunya dulu, atau hubungi admin.'
                );
            }
        }

        // Tabrakan kode booking (sangat jarang) diulang dengan kode baru;
        // tabrakan slot diterjemahkan menjadi SlotConflictException (HTTP 409);
        // lock/deadlock yang bertahan setelah retry transaksi menjadi
        // DatabaseBusyException (HTTP 503), bukan 500 mentah.
        $attempt = 0;
        while (true) {
            try {
                $booking = $this->createBookingTransaction($venue, $field, $customerName, $wa, $bookingDate, $startHour, $endHour, $source, $actor, $confirmNow, $note, $total, $dp);
                $this->scheduleCache->bump($venue->id);
                return $booking;
            } catch (PDOException $e) {
                if ($this->isUniqueViolation($e) && $this->isCodeCollision($e) && ++$attempt < 3) {
                    continue;
                }
                if ($this->isUniqueViolation($e)) {
                    throw new SlotConflictException('Slot baru saja diambil orang lain. Silakan pilih jam lain.');
                }
                if ($this->isLockContention($e)) {
                    // Retry luar dengan backoff singkat: transaksi sudah
                    // dicoba 3x di dalam; jeda acak kecil memecah kerumunan
                    // penulis yang gagal bersamaan sebelum menyerah 503.
                    if (++$attempt < 3) {
                        usleep(random_int(30, 120) * 1000);
                        continue;
                    }
                    throw new DatabaseBusyException;
                }
                throw $e;
            }
        }
    }

    private function createBookingTransaction(
        Venue $venue, Field $field, string $customerName, string $wa, CarbonImmutable $bookingDate,
        int $startHour, int $endHour, string $source, ?User $actor, bool $confirmNow, ?string $note, int $total, int $dp
    ): Booking {
        return $this->withWriteLock(fn () => DB::transaction(function () use ($venue, $field, $customerName, $wa, $bookingDate, $startHour, $endHour, $source, $actor, $confirmNow, $note, $total, $dp) {
                // Kunci baris lapangan agar pemeriksaan konflik konsisten dalam transaksi.
                Field::whereKey($field->id)->lockForUpdate()->first();

                $this->assertNoConflict($field, $bookingDate, $startHour, $endHour);

                $customer = Customer::firstOrCreate(
                    ['venue_id' => $venue->id, 'phone_wa' => $wa],
                    ['name' => $customerName]
                );
                if ($customer->name !== $customerName) {
                    $customer->update(['name' => $customerName]);
                }

                $booking = Booking::create([
                    'venue_id' => $venue->id,
                    'field_id' => $field->id,
                    'customer_id' => $customer->id,
                    'code' => $this->generateUniqueCode($bookingDate),
                    'date' => $bookingDate->toDateString(),
                    'start_hour' => $startHour,
                    'end_hour' => $endHour,
                    'total_amount' => $total,
                    'dp_amount' => $dp,
                    'status' => $confirmNow ? 'confirmed' : 'hold',
                    'hold_expires_at' => $confirmNow ? null : now($venue->timezone)->addMinutes((int) $venue->hold_minutes),
                    'source' => $source,
                    'created_by' => $actor?->id,
                    'note' => $note,
                ]);

                for ($h = $startHour; $h < $endHour; $h++) {
                    BookingSlot::create([
                        'booking_id' => $booking->id,
                        'field_id' => $field->id,
                        'date' => $bookingDate->toDateString(),
                        'hour_start' => $h,
                        'active' => true,
                        'slot_key' => BookingSlot::keyFor($field->id, $bookingDate->toDateString(), $h),
                    ]);
                }

                AuditLog::record($venue->id, $actor?->email ?? 'public', 'booking.created', 'booking', $booking->id, null, [
                    'code' => $booking->code, 'total' => $total, 'dp' => $dp, 'status' => $booking->status,
                ]);

            return $booking->load(['field', 'customer', 'slots']);
        }, self::TX_ATTEMPTS));
    }

    /** Konfirmasi DP: catat pembayaran DP (idempoten) dan ubah status menjadi confirmed. */
    public function confirmDp(Booking $booking, User $actor, string $method = 'transfer'): Booking
    {
        $result = $this->transact(function () use ($booking, $actor, $method) {
            $booking = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            if ($booking->status === 'confirmed' && $booking->paidAmount() >= $booking->dp_amount) {
                return $booking; // idempoten: klik dua kali tidak menggandakan pembayaran
            }
            if (! in_array($booking->status, ['hold', 'confirmed'], true)) {
                throw new InvalidArgumentException('Booking ini tidak bisa dikonfirmasi DP-nya karena statusnya '.$booking->status.'.');
            }
            $remainingDp = $booking->dp_amount - $booking->paidAmount();
            if ($remainingDp > 0) {
                $this->recordPaymentInternal($booking, 'dp', $remainingDp, $method, $actor);
            }
            $before = ['status' => $booking->status];
            $booking->update(['status' => 'confirmed', 'hold_expires_at' => null]);
            AuditLog::record($booking->venue_id, $actor->email, 'booking.dp_confirmed', 'booking', $booking->id, $before, ['status' => 'confirmed']);
            return $booking->fresh(['field', 'customer', 'payments']);
        });
        $this->scheduleCache->bump($result->venue_id);
        return $result;
    }

    /** Catat pembayaran (pelunasan/refund). Total pembayaran tidak boleh melebihi tagihan. */
    public function recordPayment(Booking $booking, string $kind, int $amount, string $method, User $actor): Booking
    {
        if ($amount <= 0) {
            throw new InvalidArgumentException('Jumlah pembayaran harus lebih dari 0.');
        }
        return $this->transact(function () use ($booking, $kind, $amount, $method, $actor) {
            $booking = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            $this->recordPaymentInternal($booking, $kind, $amount, $method, $actor);
            AuditLog::record($booking->venue_id, $actor->email, 'payment.recorded', 'booking', $booking->id, null, [
                'kind' => $kind, 'amount' => $amount, 'method' => $method,
            ]);
            return $booking->fresh(['field', 'customer', 'payments']);
        });
    }

    private function recordPaymentInternal(Booking $booking, string $kind, int $amount, string $method, ?User $actor): Payment
    {
        if ($kind === 'refund') {
            if ($amount > $booking->paidAmount()) {
                throw new InvalidArgumentException('Refund tidak boleh melebihi jumlah yang sudah dibayar.');
            }
        } elseif ($booking->paidAmount() + $amount > $booking->total_amount) {
            throw new InvalidArgumentException('Total pembayaran tidak boleh melebihi tagihan Rp'.number_format($booking->total_amount, 0, ',', '.').'.');
        }
        return Payment::create([
            'booking_id' => $booking->id, 'kind' => $kind, 'amount' => $amount,
            'method' => $method, 'paid_at' => now(), 'recorded_by' => $actor?->id,
        ]);
    }

    /** Batalkan booking dan bebaskan slotnya. */
    public function cancel(Booking $booking, ?User $actor, string $reason = 'cancelled'): Booking
    {
        $result = $this->transact(function () use ($booking, $actor, $reason) {
            $booking = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            if (in_array($booking->status, ['cancelled', 'expired'], true)) {
                return $booking;
            }
            $before = ['status' => $booking->status];
            $booking->update(['status' => $reason === 'expired' ? 'expired' : 'cancelled', 'hold_expires_at' => null]);
            foreach ($booking->slots()->where('active', true)->get() as $slot) {
                $slot->release();
            }
            AuditLog::record($booking->venue_id, $actor?->email ?? 'system', 'booking.'.$booking->status, 'booking', $booking->id, $before, ['status' => $booking->status]);
            return $booking->fresh(['field', 'customer', 'payments']);
        });
        $this->scheduleCache->bump($result->venue_id);
        return $result;
    }

    /**
     * Serialisasi penulis khusus SQLite.
     *
     * Transaksi DEFERRED SQLite gagal upgrade lock (SQLITE_BUSY_SNAPSHOT)
     * tanpa memanggil busy handler, dan transaction_mode=IMMEDIATE hanya
     * dihormati PHP >= 8.4. Pada deployment satu server, file lock aplikasi
     * mengubah rebutan penulis menjadi antrean rapi: transaksi berjalan
     * tanpa kontensi, retry tinggal menjadi jaring pengaman. Di MySQL dan
     * PostgreSQL lock baris sudah cukup, helper ini tidak melakukan apa-apa.
     */
    private function withWriteLock(callable $callback): mixed
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            return $callback();
        }
        $lock = Cache::store('file')->lock('arenaku:booking-write', 15);
        try {
            return $lock->block(10, $callback);
        } catch (LockTimeoutException) {
            throw new DatabaseBusyException;
        }
    }

    /**
     * Transaksi dengan retry terbatas untuk lock/deadlock.
     * DB::transaction dengan attempts>1 mengulang transaksi saat exception
     * terdeteksi sebagai konkurensi (SQLite "database is locked", MySQL
     * deadlock 1213 / lock wait timeout 1205). Bila tetap gagal setelah
     * retry, kegagalan diterjemahkan menjadi DatabaseBusyException (503).
     */
    private function transact(callable $callback): mixed
    {
        $attempt = 0;
        while (true) {
            try {
                return $this->withWriteLock(fn () => DB::transaction($callback, self::TX_ATTEMPTS));
            } catch (PDOException $e) {
                if (! $this->isLockContention($e)) {
                    throw $e;
                }
                if (++$attempt >= 3) {
                    throw new DatabaseBusyException;
                }
                usleep(random_int(30, 120) * 1000);
            }
        }
    }

    private function isLockContention(PDOException $e): bool
    {
        if ($e instanceof DeadlockException) {
            return true;
        }
        $msg = $e->getMessage();
        return str_contains($msg, 'database is locked')
            || str_contains($msg, 'database table is locked')
            || str_contains($msg, 'Deadlock found')
            || str_contains($msg, 'deadlock detected') // PostgreSQL
            || str_contains($msg, 'Lock wait timeout')
            // 40001 serialization_failure, 40P01 deadlock_detected (pgsql),
            // 55P03 lock_not_available (pgsql), 1213/1205 MySQL.
            || in_array((string) $e->getCode(), ['40001', '40P01', '55P03', '1213', '1205'], true);
    }

    /** Lepas semua hold yang kedaluwarsa; mengembalikan jumlah booking yang dilepas. */
    public function sweepExpiredHolds(): int
    {
        $expired = Booking::where('status', 'hold')
            ->whereNotNull('hold_expires_at')
            ->where('hold_expires_at', '<=', now())
            ->get();
        foreach ($expired as $booking) {
            $this->cancel($booking, null, 'expired');
        }
        return $expired->count();
    }

    private function assertValidWindow(Venue $venue, Field $field, CarbonImmutable $date, int $startHour, int $endHour): void
    {
        if ($endHour <= $startHour) {
            throw new InvalidArgumentException('Jam selesai harus setelah jam mulai.');
        }
        $duration = $endHour - $startHour;
        if ($duration < 1 || $duration > 4) {
            throw new InvalidArgumentException('Durasi booking harus 1–4 jam berurutan.');
        }
        $today = CarbonImmutable::now($venue->timezone)->startOfDay();
        if ($date->lt($today)) {
            throw new InvalidArgumentException('Tanggal booking tidak boleh di masa lampau.');
        }
        if ($date->eq($today) && $startHour <= (int) CarbonImmutable::now($venue->timezone)->format('H')) {
            throw new InvalidArgumentException('Jam mulai untuk hari ini harus setelah jam sekarang.');
        }
        $hours = $field->operatingHours()->where('day_of_week', $date->dayOfWeek)->first();
        if (! $hours) {
            throw new InvalidArgumentException('Lapangan tutup pada hari tersebut.');
        }
        if ($startHour < $hours->open_hour || $endHour > $hours->close_hour) {
            throw new InvalidArgumentException("Jam booking harus di dalam jam operasional {$hours->open_hour}.00–{$hours->close_hour}.00.");
        }
    }

    private function assertNoConflict(Field $field, CarbonImmutable $date, int $startHour, int $endHour): void
    {
        $dateStr = $date->toDateString();
        // 1) Slot booking aktif lain
        $taken = BookingSlot::where('field_id', $field->id)
            ->where('date', $dateStr)->where('active', true)
            ->whereBetween('hour_start', [$startHour, $endHour - 1])->exists();
        if ($taken) {
            throw new SlotConflictException('Sebagian jam yang dipilih sudah terisi. Silakan pilih jam lain.');
        }
        // 2) Blokir maintenance/event
        $blocked = $field->slotBlocks()->where('date', $dateStr)
            ->where('start_hour', '<', $endHour)->where('end_hour', '>', $startHour)->exists();
        if ($blocked) {
            throw new SlotConflictException('Lapangan sedang tidak tersedia (maintenance/event) pada jam tersebut.');
        }
        // 3) Jadwal rutin member
        $member = $field->memberSchedules()
            ->where('day_of_week', $date->dayOfWeek)
            ->where('valid_from', '<=', $dateStr)->where('valid_until', '>=', $dateStr)
            ->where('start_hour', '<', $endHour)->where('end_hour', '>', $startHour)->exists();
        if ($member) {
            throw new SlotConflictException('Jam tersebut sudah dipakai member rutin.');
        }
    }

    /** Batas booking berstatus hold (belum kedaluwarsa) per nomor WA untuk booking publik. */
    public const MAX_ACTIVE_HOLDS_PER_WA = 5;

    /**
     * Kode booking: ARK-YYYYMMDD-XXXXXXXX.
     * Bagian acak 8 karakter dari alfabet tanpa karakter ambigu (tanpa 0/O, 1/I/L)
     * agar sulit ditebak (anti enumerasi) dan mudah dibaca ulang lewat telepon/chat.
     */
    private function generateUniqueCode(CarbonImmutable $date): string
    {
        $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
        $max = strlen($alphabet) - 1;
        do {
            $suffix = '';
            for ($i = 0; $i < 8; $i++) {
                $suffix .= $alphabet[random_int(0, $max)];
            }
            $code = 'ARK-'.$date->format('Ymd').'-'.$suffix;
        } while (Booking::where('code', $code)->exists());
        return $code;
    }

    private function isUniqueViolation(PDOException $e): bool
    {
        $msg = $e->getMessage();
        return str_contains($msg, 'UNIQUE constraint failed') // SQLite
            || str_contains($msg, 'Duplicate entry') // MySQL
            || str_contains($msg, 'duplicate key value violates unique constraint') // PostgreSQL
            // 23000 integrity_constraint_violation (SQLite/MySQL), 23505 unique_violation (pgsql)
            || in_array((string) $e->getCode(), ['23000', '23505'], true);
    }

    private function isCodeCollision(PDOException $e): bool
    {
        $msg = $e->getMessage();
        return str_contains($msg, 'bookings.code')
            || str_contains($msg, 'bookings_code_unique')
            || str_contains($msg, "for key 'code'");
    }
}
