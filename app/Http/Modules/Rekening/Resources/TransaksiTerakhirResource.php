<?php

namespace App\Http\Modules\Rekening\Resources;

use Illuminate\Http\Request;

/**
 * Baris mutasi lintas rekening: sama dengan TransaksiNasabahResource ditambah rekening asalnya.
 */
class TransaksiTerakhirResource extends TransaksiNasabahResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [...parent::toArray($request), 'rekening_id' => $this->rekening_id];
    }
}
