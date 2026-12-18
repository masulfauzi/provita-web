<?php

namespace App\Http\Modules\Rekening\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Modules\Autodebet\Models\Autodebet;
use App\Http\Modules\Nasabah\Models\Nasabah;
use App\Http\Modules\Pengaturan\Services\PengaturanService;
use App\Http\Modules\Rekening\Models\JenisRekening;
use App\Http\Modules\Rekening\Models\Rekening;
use App\Http\Modules\Rekening\Requests\BukaRekeningRequest;
use App\Http\Modules\Rekening\Services\BukuTabunganService;
use App\Http\Modules\Rekening\Services\JenisRekeningService;
use App\Http\Modules\Rekening\Services\RekeningService;
use App\Http\Modules\Transaksi\Exceptions\TransaksiDitolakException;
use App\Http\Modules\Transaksi\Models\Transaksi;
use App\Http\Modules\Transaksi\Services\TransaksiService;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class RekeningController extends Controller
{
    public function __construct(
        protected RekeningService $service,
        protected TransaksiService $transaksi,
        protected JenisRekeningService $jenis,
        protected BukuTabunganService $buku,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Rekening::class);

        return Inertia::render('Rekening::Index', [
            'items' => $this->service->paginate(
                search: $request->string('search')->toString(),
                filters: $request->only('jenis_rekening_id', 'status'),
                perPage: $request->integer('per_page', 15),
            ),
            'filters' => $request->only('search', 'jenis_rekening_id', 'status'),
            'jenisOptions' => $this->jenis->options(),
        ]);
    }

    /**
     * Unduh Excel semua rekening yang cocok dengan pencarian & filter daftar (semua halaman).
     */
    public function ekspor(Request $request): BinaryFileResponse
    {
        Gate::authorize('viewAny', Rekening::class);

        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'jenis_rekening_id' => ['nullable', 'uuid'],
            'status' => ['nullable', Rule::in([Rekening::AKTIF, Rekening::TUTUP])],
        ]);

        $search = trim((string) ($data['search'] ?? ''));
        $filters = Arr::only($data, ['jenis_rekening_id', 'status']);

        $export = $this->service->ekspor($search, $filters, $request->user());
        $response = Excel::download($export, 'rekening_'.now()->format('Y-m-d_Hi').'.xlsx');
        $this->service->catatEkspor($request->user(), $search, $filters, $export);

        // Berisi data pribadi nasabah: jangan disimpan cache browser/proxy.
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    public function cari(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Rekening::class);

        return response()->json($this->service->cariAktif($request->string('q')->toString(), nonUtama: $request->boolean('non_utama')));
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', Rekening::class);

        $nasabah = $request->filled('nasabah')
            ? Nasabah::query()
                ->withCount(['rekening as rekening_aktif' => fn ($q) => $q->where('status', Rekening::AKTIF)])
                ->whereKey($request->string('nasabah'))
                ->first(['id', 'nomor', 'nama', 'kelas', 'jenis', 'is_active'])
            : null;

        return Inertia::render('Rekening::Create', [
            'nasabah' => $nasabah,
            'jenisOptions' => $this->jenis->options(hanyaAktif: true),
            // Nasabah lembaga hanya boleh membuka Tabungan Pelajar (lihat RekeningService::pastikanBolehBuka()).
            'jenisLembaga' => JenisRekening::query()->aktif()->where('kode', JenisRekening::TABUNGAN)->value('id'),
            'setoranAwalMinimal' => app(PengaturanService::class)->uang('setoran_awal_minimal'),
        ]);
    }

    public function store(BukaRekeningRequest $request): RedirectResponse
    {
        try {
            $rekening = $this->service->buka(
                Nasabah::findOrFail($request->validated('nasabah_id')),
                JenisRekening::findOrFail($request->validated('jenis_rekening_id')),
                (string) $request->validated('setoran_awal'),
                $request->user(),
            );
        } catch (TransaksiDitolakException $e) {
            // Mis. sesi kas belum dibuka: setoran awal ditolak, rekening batal dibuat.
            throw ValidationException::withMessages(['setoran_awal' => $e->getMessage()]);
        }

        return redirect()->route('rekening.show', $rekening)
            ->with('success', "Rekening {$rekening->nomor} dibuka dengan setoran awal ".Money::format($rekening->saldo).'.');
    }

    public function show(Request $request, Rekening $rekening): Response
    {
        Gate::authorize('view', $rekening);

        $rekening->load(['nasabah:id,nomor,nama,nis,kelas,jenis,is_active', 'jenisRekening:id,kode,nama,prefix']);

        return Inertia::render('Rekening::Show', [
            'rekening' => $rekening,
            'mutasi' => $this->transaksi->bukuTabungan($rekening, $request->integer('per_page', 25))
                ->through(fn (Transaksi $t) => [
                    ...$t->only('id', 'urut', 'tanggal', 'jenis', 'nominal', 'mutasi', 'saldo_sesudah', 'keterangan', 'pembalik_dari_id', 'created_at'),
                    'petugas' => $t->user?->name,
                    'sudah_dibalik' => $t->pembalik !== null,
                ]),
            'jenisTransaksi' => Transaksi::JENIS,
            'belumDicetak' => fn () => $this->buku->jumlahBelumDicetak($rekening),
            // Autodebet hanya untuk rekening selain rekening utama (jenis ber-prefix).
            'autodebet' => fn () => class_exists(Autodebet::class) && $rekening->jenisRekening?->prefix !== null
                ? ['ada' => true, 'item' => Autodebet::query()->where('rekening_id', $rekening->id)->latest()->first()
                    ?->only('id', 'nominal', 'periode', 'hari', 'target', 'terkumpul', 'status')]
                : ['ada' => false, 'item' => null],
            'penutupan' => $rekening->isAktif() ? [
                'biaya' => $this->transaksi->biayaPenutupan($rekening->saldo),
                'diserahkan' => Money::sub($rekening->saldo, $this->transaksi->biayaPenutupan($rekening->saldo)),
            ] : null,
        ]);
    }

    /**
     * Halaman cetak buku tabungan: pilih mutasi (belum dicetak / rentang nomor / rentang
     * tanggal, lalu centang manual) dan posisi baris mulai di halaman buku.
     */
    public function cetak(Request $request, Rekening $rekening): Response
    {
        Gate::authorize('view', $rekening);

        $filter = $request->validate([
            'mode' => ['nullable', 'in:belum,nomor,tanggal'],
            'dari_no' => ['nullable', 'integer', 'min:1'],
            'sampai_no' => ['nullable', 'integer', 'min:1'],
            'dari' => ['nullable', 'date_format:Y-m-d'],
            'sampai' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $rekening->load('nasabah:id,nomor,nama,kelas');

        return Inertia::render('Rekening::Cetak', [
            'rekening' => $rekening->only('id', 'nomor', 'nasabah'),
            'filter' => ['mode' => 'belum', ...$filter],
            'baris' => $this->buku->baris($rekening, $filter),
            'posisi' => $this->buku->posisiBerikutnya($rekening),
            'terakhir' => $this->buku->posisiTerakhir($rekening),
            'tataLetak' => $this->buku->tataLetak(),
        ]);
    }

    public function catatCetak(Request $request, Rekening $rekening): RedirectResponse
    {
        $data = $request->validate([
            'transaksi' => ['required', 'array', 'min:1'],
            'transaksi.*' => ['uuid'],
            'halaman' => ['required', 'integer', 'min:1', 'max:999'],
            'baris' => ['required', 'integer', 'min:1'],
        ], attributes: ['transaksi' => 'baris mutasi']);

        $jumlah = $this->buku->catat($rekening, $data['transaksi'], (int) $data['halaman'], (int) $data['baris'], $request->user());
        $berikutnya = $this->buku->posisiBerikutnya($rekening);

        return back()->with('success', "{$jumlah} baris ditandai sudah dicetak. Cetak berikutnya mulai halaman {$berikutnya['halaman']} baris {$berikutnya['baris']}.");
    }

    public function tutup(Request $request, Rekening $rekening): RedirectResponse
    {
        Gate::authorize('close', $rekening);

        try {
            $hasil = $this->service->tutup($rekening, $request->user());
        } catch (TransaksiDitolakException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Rekening {$rekening->nomor} ditutup. Uang yang diserahkan ke nasabah: "
            .Money::format($hasil['diserahkan']).' (biaya administrasi '.Money::format($hasil['biaya']).').');
    }
}
