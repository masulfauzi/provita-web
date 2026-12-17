<?php

namespace App\Http\Modules\IbNasabah\Models;

use App\Http\Modules\Nasabah\Models\Nasabah;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Kode aktivasi Internet Banking (hanya hash-nya), lihat KodeAktivasiService.
 *
 * @property string $nasabah_id
 * @property string $kode_hash
 * @property Carbon $berlaku_sampai
 * @property Carbon|null $dipakai_at
 */
class KodeAktivasi extends Model
{
    use HasUuids;

    protected $table = 'kode_aktivasi';

    protected $fillable = ['nasabah_id', 'kode_hash', 'berlaku_sampai', 'dipakai_at', 'diterbitkan_oleh'];

    protected $hidden = ['kode_hash'];

    protected function casts(): array
    {
        return [
            'berlaku_sampai' => 'datetime',
            'dipakai_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Nasabah, $this>
     */
    public function nasabah(): BelongsTo
    {
        return $this->belongsTo(Nasabah::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function penerbit(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diterbitkan_oleh');
    }

    /**
     * Belum dipakai dan belum kedaluwarsa.
     *
     * @param  Builder<KodeAktivasi>  $query
     */
    public function scopeBerlaku(Builder $query): void
    {
        $query->whereNull('dipakai_at')->where('berlaku_sampai', '>', now());
    }

    public function masihBerlaku(): bool
    {
        return $this->dipakai_at === null && $this->berlaku_sampai->isFuture();
    }
}
