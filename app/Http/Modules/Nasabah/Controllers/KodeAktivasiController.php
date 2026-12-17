<?php

namespace App\Http\Modules\Nasabah\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Modules\IbNasabah\Services\KodeAktivasiService;
use App\Http\Modules\Nasabah\Models\Nasabah;
use App\Http\Modules\Nasabah\Requests\TerbitkanKodeMassalRequest;
use App\Http\Modules\Pengaturan\Services\PengaturanService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Penerbitan kode aktivasi Internet Banking. Kode hanya ada di respons penerbitan (JSON/PDF biasa,
 * bukan props Inertia, karena props tersimpan di riwayat browser) dan tidak bisa ditampilkan lagi.
 */
class KodeAktivasiController extends Controller
{
    protected const TANPA_SIMPAN = ['Cache-Control' => 'no-store, private', 'Pragma' => 'no-cache'];

    public function __construct(protected KodeAktivasiService $service) {}

    public function index(): Response
    {
        return Inertia::render('Nasabah::KodeAktivasi', [
            'kelas' => $this->service->ringkasanKelas(),
            'hariBerlaku' => (int) config('ib.kode_aktivasi.hari_berlaku'),
            'maksimal' => (int) config('ib.kode_aktivasi.maks_massal'),
            'kodeWajib' => $this->service->wajib(),
        ]);
    }

    /**
     * Satu kode untuk satu nasabah, beserta slip PDF (base64).
     */
    public function store(Request $request, Nasabah $nasabah): JsonResponse
    {
        Gate::authorize('view', $nasabah);

        $hasil = $this->service->terbitkan($nasabah, $request->user(), $request->boolean('ganti'), $this->pdf(...));

        return response()->json([
            'kode' => $hasil['slip']['kode'],
            'berlaku_sampai' => $hasil['slip']['berlaku_sampai']->toIso8601String(),
            'slip_pdf' => base64_encode($hasil['pdf']),
        ], 201, self::TANPA_SIMPAN);
    }

    /**
     * Slip untuk semua siswa di kelas yang dipilih, sebagai satu PDF di respons ini juga.
     */
    public function massal(TerbitkanKodeMassalRequest $request): HttpResponse
    {
        set_time_limit(180);

        $hasil = $this->service->terbitkanMassal(
            $request->validated('kelas'),
            $request->user(),
            $request->boolean('ganti'),
            $this->pdf(...),
        );

        return response($hasil['pdf'], 200, [
            ...self::TANPA_SIMPAN,
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="kode-aktivasi.pdf"',
            'X-Jumlah-Kode' => (string) $hasil['jumlah'],
        ]);
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $slip
     */
    protected function pdf(Collection $slip): string
    {
        return Pdf::loadView('ib.slip-kode-aktivasi', [
            'halaman' => $slip->chunk(10),
            'namaBank' => app(PengaturanService::class)->get('nama_bank') ?: config('app.name'),
            'alamatIb' => preg_replace('#^https?://|/+$#', '', (string) config('ib.url')),
        ])->setPaper('a4')->output();
    }
}
