<?php

namespace App\Http\Modules\Nasabah\Requests;

use Illuminate\Foundation\Http\FormRequest;

class TerbitkanKodeMassalRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'kelas' => ['required', 'array', 'min:1', 'max:200'],
            'kelas.*' => ['string', 'max:100', 'distinct'],
            // true = kode yang masih berlaku ikut diganti (kode lama hangus).
            'ganti' => ['required', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return ['kelas.required' => 'Pilih minimal satu kelas.'];
    }
}
