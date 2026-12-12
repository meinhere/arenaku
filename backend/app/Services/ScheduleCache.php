<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;

/**
 * Versi cache jadwal publik per venue.
 *
 * Grid jadwal di-cache 45 detik, tetapi setiap mutasi yang mengubah isi
 * grid (booking dibuat/dikonfirmasi/dibatalkan, slot dikunci, member,
 * tarif, pengaturan, lapangan) menaikkan nomor versi venue sehingga
 * kunci cache lama langsung tidak terpakai — pengunjung berikutnya
 * membaca grid segar, bukan menunggu TTL habis. Kunci lama kedaluwarsa
 * sendiri lewat TTL.
 */
class ScheduleCache
{
    public const TTL_SECONDS = 45;

    public function version(int $venueId): int
    {
        return (int) Cache::get($this->versionKey($venueId), 1);
    }

    /** Batalkan seluruh cache jadwal venue ini (naikkan versi). */
    public function bump(int $venueId): void
    {
        try {
            // forever: versi tidak boleh hilang saat entri grid kedaluwarsa,
            // kalau tidak versi kembali ke 1 dan kunci lama bisa hidup lagi.
            Cache::forever($this->versionKey($venueId), $this->version($venueId) + 1);
        } catch (\Throwable $e) {
            // Invalidasi gagal (mis. cache store database ikut terkunci saat
            // balapan booking) tidak boleh menggagalkan mutasi yang sudah
            // berhasil; grid lama kedaluwarsa sendiri dalam TTL 45 detik.
            report($e);
        }
    }

    public function gridKey(int $venueId, int $fieldId, string $startDate, int $days): string
    {
        return "schedule:v{$this->version($venueId)}:field:{$fieldId}:{$startDate}:{$days}";
    }

    private function versionKey(int $venueId): string
    {
        return "schedule:version:venue:{$venueId}";
    }
}
