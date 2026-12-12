<?php
namespace App\Exceptions;
use RuntimeException;
/**
 * Dilempar bila database tetap terkunci/deadlock setelah retry terbatas.
 * Diterjemahkan menjadi HTTP 503 dengan pesan jujur — bukan 500 mentah —
 * agar klien tahu ini gangguan sesaat yang layak dicoba lagi.
 */
class DatabaseBusyException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Sistem sedang sibuk memproses booking lain. Silakan coba lagi beberapa detik lagi.');
    }
}
