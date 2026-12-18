<?php

namespace App\Http\Modules\IbNasabah\Exceptions;

use RuntimeException;

/**
 * Nasabah ternyata tidak boleh memakai Internet Banking saat langkah 2 (mis. jenisnya diubah menjadi
 * lembaga setelah langkah 1). Dijawab sama dengan verifikasi yang tidak berlaku.
 */
class AktivasiTidakTersedia extends RuntimeException {}
