<?php

namespace App\Http\Modules\IbNasabah\Models;

use App\Http\Modules\IbNasabah\Database\Factories\AkunNasabahFactory;
use App\Http\Modules\Nasabah\Models\Nasabah;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\HasApiTokens;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Akun login Internet Banking nasabah (guard `nasabah`). Satu nasabah satu akun, dibuat sendiri
 * oleh nasabah lewat aktivasi; login dengan No. HP + password.
 *
 * @property string $nasabah_id
 * @property string $no_hp
 * @property Carbon|null $diaktivasi_at
 * @property int $versi_sesi
 * @property bool $is_active
 */
class AkunNasabah extends Authenticatable
{
    /** @use HasFactory<AkunNasabahFactory> */
    use HasApiTokens, HasFactory, HasUuids;

    protected $table = 'akun_nasabah';

    protected $fillable = [
        'nasabah_id',
        'no_hp',
        'password',
        'diaktivasi_at',
        'password_diganti_at',
        'is_active',
    ];

    protected $hidden = ['password', 'remember_token'];

    /** Sama dengan default kolom, agar model yang baru dibuat langsung punya nilainya. */
    protected $attributes = [
        'versi_sesi' => 0,
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'diaktivasi_at' => 'datetime',
            'password_diganti_at' => 'datetime',
            'versi_sesi' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    protected static function newFactory(): AkunNasabahFactory
    {
        return AkunNasabahFactory::new();
    }

    /**
     * @return BelongsTo<Nasabah, $this>
     */
    public function nasabah(): BelongsTo
    {
        return $this->belongsTo(Nasabah::class);
    }

    /**
     * @return HasMany<LoginNasabah, $this>
     */
    public function riwayatLogin(): HasMany
    {
        return $this->hasMany(LoginNasabah::class);
    }

    /**
     * Akun dan nasabahnya sama-sama aktif, dan nasabahnya bukan lembaga (Internet Banking dan
     * aplikasi mobile tidak tersedia untuk lembaga). Diperiksa di setiap request, jadi sesi dan
     * token lembaga yang sudah ada langsung ditolak.
     */
    public function bisaLogin(): bool
    {
        $nasabah = $this->nasabah;

        return $this->is_active && (bool) $nasabah?->is_active && ! $nasabah->isLembaga();
    }

    /**
     * Bearer token yang dipakai request ini; null bila login lewat sesi cookie.
     */
    public function tokenAktif(): ?PersonalAccessToken
    {
        $token = $this->currentAccessToken();

        return $token instanceof PersonalAccessToken ? $token : null;
    }

    /**
     * Keluarkan semua sesi yang sedang berjalan (dipakai saat password diganti/direset).
     */
    public function naikkanVersiSesi(): void
    {
        $this->forceFill(['versi_sesi' => (int) $this->versi_sesi + 1])->save();
    }
}
