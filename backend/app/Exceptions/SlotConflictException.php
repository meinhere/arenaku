<?php
namespace App\Exceptions;
use RuntimeException;
/** Dilempar bila slot yang diminta sudah terisi/terkunci; diterjemahkan menjadi HTTP 409. */
class SlotConflictException extends RuntimeException {}
