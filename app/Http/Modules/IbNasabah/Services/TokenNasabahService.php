<?php

namespace App\Http\Modules\IbNasabah\Services;

use App\Http\Modules\IbNasabah\Models\AkunNasabah;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\NewAccessToken;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;

/**
 * Bearer token aplikasi mobile nasabah (tabel personal_access_tokens, terpisah dari token petugas
 * lewat pemilik dan ability).
 */
class TokenNasabahService
{
    public const ABILITY = 'nasabah';

    /**
     * Terbitkan token untuk akun yang password-nya baru saja diperiksa. Null bila akun dihapus,
     * dinonaktifkan, atau password-nya diganti di antara pemeriksaan dan penerbitan, supaya tidak
     * ada token yang lolos dari pencabutan.
     */
    public function terbitkan(AkunNasabah $akun, string $perangkat): ?NewAccessToken
    {
        return DB::transaction(function () use ($akun, $perangkat) {
            $terkini = AkunNasabah::query()->whereKey($akun->id)->lockForUpdate()->first();

            if (! $terkini || $terkini->password !== $akun->password || ! $terkini->bisaLogin()) {
                return null;
            }

            return $terkini->createToken(
                $perangkat,
                [self::ABILITY],
                now()->addDays(max(1, (int) config('ib.token.hari_berlaku', 30))),
            );
        });
    }

    /**
     * Akun pemilik token, atau null bila token tidak dikenal, milik petugas, tanpa ability
     * `nasabah`, kedaluwarsa, atau akun/nasabahnya nonaktif.
     */
    public function kenali(?string $bearer): ?AkunNasabah
    {
        if (blank($bearer)) {
            return null;
        }

        /** @var PersonalAccessToken|null $token */
        $token = Sanctum::personalAccessTokenModel()::findToken($bearer);

        // Token nasabah selalu punya masa berlaku; tanpa expires_at dianggap tidak sah.
        if (! $token || ! $token->expires_at?->isFuture() || ! $token->can(self::ABILITY)) {
            return null;
        }

        $akun = $token->tokenable;

        if (! $akun instanceof AkunNasabah || ! $akun->bisaLogin()) {
            return null;
        }

        $token->forceFill(['last_used_at' => now()])->save();

        return $akun->withAccessToken($token);
    }
}
