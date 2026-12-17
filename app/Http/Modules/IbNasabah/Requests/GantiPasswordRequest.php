<?php

namespace App\Http\Modules\IbNasabah\Requests;

use App\Http\Modules\IbNasabah\Models\AkunNasabah;
use App\Http\Modules\IbNasabah\Rules\PasswordNasabah;
use App\Http\Modules\IbNasabah\Rules\PasswordSaatIni;
use App\Http\Modules\IbNasabah\Services\AkunNasabahService;
use Illuminate\Foundation\Http\FormRequest;

class GantiPasswordRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var AkunNasabah $akun */
        $akun = $this->user('nasabah');
        $terlarang = app(AkunNasabahService::class)->identitasTerlarang($akun->nasabah, $akun->no_hp);

        $lama = $this->input('password_lama');

        return [
            'password_lama' => ['bail', 'required', 'string', new PasswordSaatIni($akun)],
            'password' => ['bail', 'required', 'string', 'max:255', new PasswordNasabah($terlarang, is_string($lama) ? $lama : null)],
            'password_confirmation' => ['required', 'same:password'],
        ];
    }

    public function messages(): array
    {
        return [
            'password_lama.required' => 'Password saat ini wajib diisi.',
            'password.required' => 'Password baru wajib diisi.',
            'password_confirmation.required' => 'Konfirmasi password wajib diisi.',
            'password_confirmation.same' => 'Konfirmasi password tidak sama.',
        ];
    }
}
