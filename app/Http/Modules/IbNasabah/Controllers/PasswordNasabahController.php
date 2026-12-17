<?php

namespace App\Http\Modules\IbNasabah\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Middleware\AutentikasiNasabah;
use App\Http\Modules\IbNasabah\Models\AkunNasabah;
use App\Http\Modules\IbNasabah\Requests\GantiPasswordRequest;
use App\Http\Modules\IbNasabah\Services\AkunNasabahService;
use Illuminate\Http\JsonResponse;

class PasswordNasabahController extends Controller
{
    public function __construct(protected AkunNasabahService $service) {}

    /**
     * Ganti password. Sesi dan token lain (perangkat lain) dikeluarkan; sesi/token ini tetap login.
     */
    public function update(GantiPasswordRequest $request): JsonResponse
    {
        /** @var AkunNasabah $akun */
        $akun = $request->user('nasabah');

        $this->service->gantiPassword($akun, $request->validated('password'));

        if (! $akun->tokenAktif()) {
            $request->session()->regenerate();
            $request->session()->put(AutentikasiNasabah::KUNCI_VERSI, $akun->versi_sesi);
        }

        activity('nasabah')->performedOn($akun->nasabah)->causedBy($akun)->event('ganti_password')
            ->withProperties(['ip' => $request->ip()])
            ->log('Password Internet Banking diganti');

        return response()->json(['message' => 'Password berhasil diganti.']);
    }
}
