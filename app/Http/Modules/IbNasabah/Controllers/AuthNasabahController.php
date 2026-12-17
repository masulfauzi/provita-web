<?php

namespace App\Http\Modules\IbNasabah\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Middleware\AutentikasiNasabah;
use App\Http\Modules\IbNasabah\Models\AkunNasabah;
use App\Http\Modules\IbNasabah\Resources\MeResource;
use App\Http\Modules\IbNasabah\Services\AkunNasabahService;
use App\Http\Modules\IbNasabah\Services\BatasPasswordService;
use App\Http\Modules\IbNasabah\Services\TokenNasabahService;
use App\Http\Modules\IbNasabah\Support\BatasPercobaan;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

class AuthNasabahController extends Controller
{
    public const PESAN_GAGAL = 'No. HP atau password salah.';

    public function __construct(protected AkunNasabahService $akun, protected BatasPasswordService $password) {}

    /**
     * Login web (provita-ib): sesi cookie.
     */
    public function login(Request $request): JsonResponse
    {
        $akun = $this->periksaKredensial($request, $this->validasiLogin($request));

        Auth::guard('nasabah')->login($akun);
        $request->session()->regenerate();
        $request->session()->put(AutentikasiNasabah::KUNCI_VERSI, $akun->versi_sesi);

        $this->akun->catatLogin($akun, $request, true);
        $this->log($akun, 'login', 'Login Internet Banking', $request);

        return response()->json(['data' => new MeResource($akun)]);
    }

    /**
     * Login aplikasi mobile: Bearer token, tanpa sesi. Batas gagal login dipakai bersama login web.
     */
    public function buatToken(Request $request, TokenNasabahService $token): JsonResponse
    {
        $data = $this->validasiLogin($request, [
            'device_name' => ['required', 'string', 'max:100'],
        ], [
            'device_name.required' => 'Nama perangkat wajib diisi.',
            'device_name.max' => 'Nama perangkat maksimal 100 karakter.',
        ]);

        $akun = $this->periksaKredensial($request, $data, $data['device_name']);
        $baru = $token->terbitkan($akun, $data['device_name']);

        if (! $baru) {
            $batas = $this->password->login($data['no_hp'], $request->ip());
            $batas->ambil();
            $this->gagal($batas);
        }

        $this->akun->catatLogin($akun, $request, true, $data['device_name']);
        $this->log($akun, 'login', 'Login Internet Banking (aplikasi mobile)', $request, $data['device_name']);

        return response()->json(['data' => [
            'token' => $baru->plainTextToken,
            'kedaluwarsa' => $baru->accessToken->expires_at->toIso8601String(),
            'nasabah' => new MeResource($akun),
        ]], 201);
    }

    /**
     * Logout aplikasi mobile: hanya token yang dipakai request ini yang dicabut.
     */
    public function cabutToken(Request $request): Response
    {
        abort_unless((bool) $request->user('nasabah')->tokenAktif(), 400, 'Permintaan ini tidak memakai token. Gunakan logout.');

        return $this->logout($request);
    }

    /**
     * @param  array<string, mixed>  $aturan
     * @param  array<string, string>  $pesan
     * @return array<string, string>
     */
    protected function validasiLogin(Request $request, array $aturan = [], array $pesan = []): array
    {
        return $request->validate([
            'no_hp' => ['required', 'string', 'max:30'],
            'password' => ['required', 'string', 'max:255'],
            ...$aturan,
        ], ['no_hp.required' => 'No. HP wajib diisi.', 'password.required' => 'Password wajib diisi.', ...$pesan]);
    }

    /**
     * Akun dari No. HP (format 08…, 62…, atau +62…) + password. No. HP tidak dikenal, akun nonaktif,
     * dan password salah dijawab sama, termasuk lama prosesnya. Batas gagal: lihat BatasPasswordService.
     *
     * @param  array<string, string>  $data
     *
     * @throws HttpResponseException
     */
    protected function periksaKredensial(Request $request, array $data, ?string $perangkat = null): AkunNasabah
    {
        $batas = $this->password->login($data['no_hp'], $request->ip());
        $batas->ambil();

        $akun = $this->akun->cariAkun($data['no_hp']);

        // Password selalu diperiksa lebih dulu, juga untuk akun nonaktif, agar lamanya sama.
        if (! $this->password->cocok($data['password'], $akun) || ! $akun->bisaLogin()) {
            if ($akun) {
                $this->akun->catatLogin($akun, $request, false, $perangkat);
            }

            $this->gagal($batas);
        }

        $batas->lupakan();

        return $akun;
    }

    /**
     * Jawab 422 dengan pesan yang sama untuk semua penyebab.
     *
     * @throws HttpResponseException
     */
    protected function gagal(BatasPercobaan $batas): never
    {
        throw new HttpResponseException(response()->json([
            'message' => self::PESAN_GAGAL,
            'errors' => ['no_hp' => [self::PESAN_GAGAL]],
            'sisa_percobaan' => $batas->sisa(),
        ], 422));
    }

    public function logout(Request $request): Response
    {
        /** @var AkunNasabah $akun */
        $akun = Auth::guard('nasabah')->user();

        if ($token = $akun->tokenAktif()) {
            $this->log($akun, 'logout', 'Logout Internet Banking (aplikasi mobile)', $request, $token->name);
            $token->delete();

            return response()->noContent();
        }

        $this->log($akun, 'logout', 'Logout Internet Banking', $request);

        Auth::guard('nasabah')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['data' => new MeResource(Auth::guard('nasabah')->user()->load('nasabah'))]);
    }

    protected function log(AkunNasabah $akun, string $event, string $pesan, Request $request, ?string $perangkat = null): void
    {
        activity('nasabah')->performedOn($akun->nasabah)->causedBy($akun)->event($event)
            ->withProperties(['ip' => $request->ip(), 'perangkat' => $perangkat ?? $this->akun->perangkat($request->userAgent())])
            ->log($pesan);
    }
}
