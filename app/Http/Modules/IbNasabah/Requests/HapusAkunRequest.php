<?php

namespace App\Http\Modules\IbNasabah\Requests;

use Illuminate\Foundation\Http\FormRequest;

class HapusAkunRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'password' => ['bail', 'required', 'string', 'current_password:nasabah'],
        ];
    }

    public function messages(): array
    {
        return [
            'password.required' => 'Password saat ini wajib diisi.',
            'password.current_password' => 'Password saat ini salah.',
        ];
    }
}
