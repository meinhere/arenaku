<?php
namespace App\Services;
/** Normalisasi & validasi nomor WhatsApp Indonesia ke format 62xxxxxxxxxx. */
class PhoneNumber
{
    public static function normalize(?string $raw): ?string
    {
        if ($raw === null) return null;
        $digits = preg_replace('/\D+/', '', $raw);
        if ($digits === '' || $digits === null) return null;
        if (str_starts_with($digits, '0')) $digits = '62'.substr($digits, 1);
        elseif (str_starts_with($digits, '8')) $digits = '62'.$digits;
        return $digits;
    }
    public static function isValid(?string $raw): bool
    {
        $n = self::normalize($raw);
        if ($n === null) return false;
        // 62 + 9..13 digit, digit setelah 62 harus 8 (nomor seluler Indonesia)
        return (bool) preg_match('/^628\d{8,12}$/', $n);
    }
    /** Samarkan nomor untuk respons publik: 62812*****890. */
    public static function mask(?string $raw): string
    {
        $n = self::normalize($raw) ?? '';
        if (strlen($n) <= 8) return '***';
        return substr($n, 0, 5).str_repeat('*', strlen($n) - 8).substr($n, -3);
    }
}
