<?php

namespace App\Http\Modules\IbNasabah\Support;

use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Beberapa batas percobaan gagal yang berlaku bersamaan, mis. per No. HP + IP dan per No. HP.
 * Percobaan dihitung sebelum diperiksa lalu dihapus bila berhasil, sehingga permintaan yang
 * dikirim serentak tidak bisa melewati batas.
 */
class BatasPercobaan
{
    /**
     * @param  list<array{kunci: string, maks: int, detik: int}>  $batas
     */
    public function __construct(protected array $batas, protected string $pesan) {}

    /**
     * Hitung satu percobaan.
     *
     * @throws HttpResponseException 429 bila salah satu batas sudah habis
     */
    public function ambil(): void
    {
        foreach ($this->batas as $b) {
            if (RateLimiter::tooManyAttempts($b['kunci'], $b['maks'])) {
                $this->tolak($b['kunci']);
            }
        }

        foreach ($this->batas as $b) {
            if (RateLimiter::hit($b['kunci'], $b['detik']) > $b['maks']) {
                $this->tolak($b['kunci']);
            }
        }
    }

    /**
     * Sisa percobaan dari batas yang paling dekat habis.
     */
    public function sisa(): int
    {
        return max(0, min(array_map(fn ($b) => $b['maks'] - (int) RateLimiter::attempts($b['kunci']), $this->batas)));
    }

    public function lupakan(): void
    {
        foreach ($this->batas as $b) {
            RateLimiter::clear($b['kunci']);
        }
    }

    /**
     * @throws HttpResponseException
     */
    protected function tolak(string $kunci): never
    {
        $detik = max(1, RateLimiter::availableIn($kunci));

        throw new HttpResponseException(new JsonResponse([
            'message' => $this->pesan.' Coba lagi dalam '.(int) ceil($detik / 60).' menit.',
            'retry_after' => $detik,
        ], 429, ['Retry-After' => (string) $detik]));
    }
}
