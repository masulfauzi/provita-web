<?php

namespace App\Http\Modules\Nasabah\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Modules\IbNasabah\Services\AkunNasabahService;
use App\Http\Modules\IbNasabah\Services\KodeAktivasiService;
use App\Http\Modules\Nasabah\Exceptions\DataSiswaTidakTersedia;
use App\Http\Modules\Nasabah\Models\Nasabah;
use App\Http\Modules\Nasabah\Requests\StoreNasabahRequest;
use App\Http\Modules\Nasabah\Requests\UpdateNasabahRequest;
use App\Http\Modules\Nasabah\Services\DataSiswaService;
use App\Http\Modules\Nasabah\Services\NasabahService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class NasabahController extends Controller
{
    public function __construct(protected NasabahService $service) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Nasabah::class);

        return Inertia::render('Nasabah::Index', [
            'items' => $this->service->paginate(
                search: $request->string('search')->toString(),
                filters: $request->only('jenis', 'kelas', 'status'),
                perPage: $request->integer('per_page', 15),
            ),
            'filters' => $request->only('search', 'jenis', 'kelas', 'status'),
            'kelas' => $this->service->daftarKelas(),
            ...$this->options(),
        ]);
    }

    /**
     * Pencarian nasabah aktif untuk AutoComplete (mis. saat membuka rekening).
     */
    public function cari(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Nasabah::class);

        $jenis = $request->validate(['jenis' => ['nullable', 'in:'.implode(',', array_keys(Nasabah::JENIS))]])['jenis'] ?? null;

        return response()->json($this->service->cariAktif($request->string('q')->toString(), jenis: $jenis));
    }

    /**
     * Memeriksa NISN ke API sekolah (lewat server agar tidak terhalang CORS) dan
     * memastikan NISN tersebut belum terdaftar sebagai nasabah.
     */
    public function periksaNisn(Request $request, DataSiswaService $dataSiswa): JsonResponse
    {
        $nisn = $request->validate(['nisn' => ['required', 'digits:10']])['nisn'];

        $terdaftar = Nasabah::query()->where('nisn', $nisn)->first(['id', 'nomor', 'nama']);

        if ($terdaftar) {
            return response()->json(['status' => 'terdaftar', 'nasabah' => $terdaftar]);
        }

        try {
            $data = $dataSiswa->cari($nisn);
        } catch (DataSiswaTidakTersedia $e) {
            report($e);

            return response()->json(['status' => 'gagal', 'message' => $e->getMessage()], 503);
        }

        return response()->json($data ? ['status' => 'ditemukan', 'data' => $data] : ['status' => 'tidak_ditemukan']);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', Nasabah::class);

        // Dari menu Daftar siswa: NISN diisikan dan langsung diperiksa ke API sekolah.
        $nisn = $request->string('nisn')->toString();

        return Inertia::render('Nasabah::Create', [
            'nisn' => preg_match('/^\d{10}$/', $nisn) ? $nisn : null,
            'kelas' => $this->service->daftarKelas(),
            ...$this->options(),
        ]);
    }

    public function store(StoreNasabahRequest $request): RedirectResponse
    {
        $nasabah = $this->service->create($request->validated());

        return redirect()->route('nasabah.show', $nasabah)
            ->with('success', "Nasabah {$nasabah->nama} terdaftar dengan nomor {$nasabah->nomor}.");
    }

    public function show(Request $request, Nasabah $nasabah, KodeAktivasiService $kode): Response
    {
        Gate::authorize('view', $nasabah);

        return Inertia::render('Nasabah::Show', [
            'item' => $nasabah,
            'rekening' => $nasabah->rekening()
                ->with('jenisRekening:id,nama')
                ->orderByRaw("status = 'aktif' desc")
                ->orderBy('nomor')
                ->get(['id', 'nomor', 'jenis_rekening_id', 'saldo', 'status', 'tanggal_buka', 'tanggal_tutup']),
            'akunIb' => $this->statusAkunIb($nasabah),
            // Lembaga tidak bisa memakai Internet Banking, jadi tidak ada kode aktivasi.
            'kodeAktivasi' => ! $nasabah->isLembaga() && $request->user()->can('nasabah.kode_aktivasi') ? $kode->status($nasabah) : null,
            'kodeWajib' => $kode->wajib(),
            ...$this->options(),
        ]);
    }

    public function edit(Nasabah $nasabah): Response
    {
        Gate::authorize('update', $nasabah);

        return Inertia::render('Nasabah::Edit', [
            'item' => $nasabah,
            'kelas' => $this->service->daftarKelas(),
            ...$this->options(),
        ]);
    }

    public function update(UpdateNasabahRequest $request, Nasabah $nasabah): RedirectResponse
    {
        $this->service->update($nasabah, $request->validated());

        return redirect()->route('nasabah.show', $nasabah)->with('success', 'Data nasabah berhasil diperbarui.');
    }

    public function toggleActive(Nasabah $nasabah): RedirectResponse
    {
        Gate::authorize('toggleActive', $nasabah);

        $this->service->setActive($nasabah, ! $nasabah->is_active);

        return back()->with('success', $nasabah->is_active
            ? "Nasabah {$nasabah->nama} diaktifkan."
            : "Nasabah {$nasabah->nama} dinonaktifkan.");
    }

    public function destroy(Nasabah $nasabah): RedirectResponse
    {
        Gate::authorize('delete', $nasabah);

        try {
            $this->service->delete($nasabah);
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return redirect()->route('nasabah.index')->with('success', 'Nasabah berhasil dihapus.');
    }

    /**
     * @return array{jenisOptions: list<array{value: string, label: string}>, jenisKelaminOptions: list<array{value: string, label: string}>}
     */
    protected function options(): array
    {
        $toOptions = fn (array $map) => collect($map)
            ->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])
            ->values()
            ->all();

        return [
            'jenisOptions' => $toOptions(Nasabah::JENIS),
            'jenisKelaminOptions' => $toOptions(Nasabah::JENIS_KELAMIN),
            'waliOptions' => $toOptions(Nasabah::WALI_HUBUNGAN),
        ];
    }

    /**
     * Reset akun Internet Banking: akun dihapus (semua sesi berakhir), nasabah harus aktivasi ulang
     * dengan NISN/No. nasabah + nomor rekening (+ kode aktivasi baru bila wajib), lalu membuat No. HP & password baru.
     */
    public function resetAkunIb(Request $request, Nasabah $nasabah, AkunNasabahService $akun, KodeAktivasiService $kode): RedirectResponse
    {
        if (! $akun->resetAkun($nasabah, $request->user())) {
            return back()->with('error', "{$nasabah->nama} belum mengaktivasi Internet Banking.");
        }

        if ($nasabah->isLembaga()) {
            return redirect()->route('nasabah.show', $nasabah)
                ->with('success', "Akun Internet Banking lama {$nasabah->nama} dihapus. Internet Banking tidak tersedia untuk nasabah lembaga.");
        }

        return redirect()->route('nasabah.show', $nasabah)
            ->with('success', "Akun Internet Banking {$nasabah->nama} direset. Nasabah perlu aktivasi ulang".($kode->wajib() ? ' dengan kode aktivasi baru.' : '.'));
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function statusAkunIb(Nasabah $nasabah): ?array
    {
        $akun = $nasabah->akunIb()->first();

        if (! $akun) {
            return null;
        }

        return [
            'is_active' => $akun->is_active,
            'no_hp' => $akun->no_hp,
            'diaktivasi_at' => $akun->diaktivasi_at?->toIso8601String(),
            'login_terakhir' => $akun->riwayatLogin()->where('berhasil', true)->max('waktu'),
        ];
    }
}
