<?php

namespace App\Http\Modules\IbNasabah\Requests;

use App\Http\Modules\IbNasabah\Rules\PasswordSaatIni;
use Illuminate\Foundation\Http\FormRequest;

class HapusAkunRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'password' => ['bail', 'required', 'string', new PasswordSaatIni($this->user('nasabah'))],
        ];
    }

    public function messages(): array
    {
        return [
            'password.required' => 'Password saat ini wajib diisi.',
        ];
    }
}
