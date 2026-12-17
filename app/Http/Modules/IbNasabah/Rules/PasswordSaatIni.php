<?php

namespace App\Http\Modules\IbNasabah\Rules;

use App\Http\Modules\IbNasabah\Models\AkunNasabah;
use App\Http\Modules\IbNasabah\Services\BatasPasswordService;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Password yang diminta ulang dari nasabah yang sudah login. Terlalu sering salah dijawab 429.
 * Pakai setelah `bail` dan `string`.
 */
class PasswordSaatIni implements ValidationRule
{
    public function __construct(protected AkunNasabah $akun) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $service = app(BatasPasswordService::class);
        $batas = $service->konfirmasi($this->akun);
        $batas->ambil();

        if (! $service->cocok($value, $this->akun)) {
            $fail('Password saat ini salah.');

            return;
        }

        $batas->lupakan();
    }
}
