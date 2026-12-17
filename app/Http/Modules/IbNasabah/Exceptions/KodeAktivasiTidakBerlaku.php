<?php

namespace App\Http\Modules\IbNasabah\Exceptions;

use RuntimeException;

/**
 * Kode yang diverifikasi di langkah 1 sudah dipakai, diganti, atau kedaluwarsa saat langkah 2.
 */
class KodeAktivasiTidakBerlaku extends RuntimeException {}
