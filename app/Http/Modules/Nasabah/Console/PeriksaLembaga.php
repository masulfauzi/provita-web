<?php

namespace App\Http\Modules\Nasabah\Console;

use App\Http\Modules\Nasabah\Services\LembagaService;
use App\Support\Money;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

/**
 * Laporan data nasabah lembaga yang melanggar aturan lembaga (dibuat sebelum aturan berlaku).
 * Tanpa opsi hanya membaca. `--hapus-akun-ib` menghapus akun IB, token, dan kode aktivasi lembaga;
 * rekening, saldo, transaksi, dan autodebet tidak pernah disentuh.
 */
class PeriksaLembaga extends Command
{
    protected $signature = 'lembaga:periksa
        {--hapus-akun-ib : Hapus akun Internet Banking, token aplikasi, dan kode aktivasi milik lembaga}
        {--force : Lewati konfirmasi saat --hapus-akun-ib}';

    protected $description = 'Laporan nasabah lembaga: rekening berlebih/bukan Tabungan Pelajar, akun IB, dan autodebet';

    public function handle(LembagaService $service): int
    {
        $this->laporanRekening($service);
        $ib = $this->laporanIb($service);
        $this->laporanAutodebet($service);

        if (! $this->option('hapus-akun-ib')) {
            if ($ib->isNotEmpty()) {
                $this->newLine();
                $this->line('Hanya laporan; tidak ada data yang diubah. Hapus akun IB lembaga dengan: php artisan lembaga:periksa --hapus-akun-ib');
            }

            return self::SUCCESS;
        }

        $this->newLine();

        if ($ib->isEmpty()) {
            $this->components->info('Tidak ada akun IB, token, atau kode aktivasi lembaga yang perlu dihapus.');

            return self::SUCCESS;
        }

        $ringkas = sprintf('%d akun IB, %d token, dan %d kode aktivasi milik %d lembaga',
            $ib->whereNotNull('no_hp')->count(), $ib->sum('token'), $ib->sum('kode'), $ib->count());

        if (! $this->option('force') && ! $this->confirm("Hapus {$ringkas}? Rekening, saldo, dan transaksi tidak disentuh.")) {
            $this->components->warn('Dibatalkan; tidak ada data yang diubah.');

            return self::FAILURE;
        }

        $hasil = $service->hapusAkunIb($ib->pluck('id'));

        $this->components->info("Dihapus: {$hasil['akun']} akun IB (beserta tokennya) dan {$hasil['kode']} kode aktivasi. Setiap akun tercatat di Log Aktivitas.");

        return self::SUCCESS;
    }

    protected function laporanRekening(LembagaService $service): void
    {
        $baris = $service->rekeningBermasalah();

        $this->components->twoColumnDetail('<options=bold>1. Rekening aktif lembaga yang melanggar aturan</>', $baris->isEmpty() ? '<fg=green>tidak ada</>' : '');

        if ($baris->isEmpty()) {
            return;
        }

        $this->table(
            ['No. nasabah', 'Nama', 'Rekening', 'Jenis', 'Saldo', 'Masalah'],
            $baris->map(fn ($b) => [$b['nasabah'], $b['nama'], $b['rekening'], $b['jenis'], Money::format($b['saldo']), $b['masalah']])->all(),
        );

        $this->line(sprintf('Total: %d lembaga, %d rekening, saldo %s',
            $baris->unique('nasabah')->count(), $baris->count(), Money::format(Money::add('0', ...$baris->pluck('saldo')->all()))));
        $this->newLine();
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    protected function laporanIb(LembagaService $service): Collection
    {
        $baris = $service->dataIb();

        $this->components->twoColumnDetail('<options=bold>2. Lembaga dengan akun IB, token, atau kode aktivasi</>', $baris->isEmpty() ? '<fg=green>tidak ada</>' : '');

        if ($baris->isNotEmpty()) {
            $this->table(
                ['No. nasabah', 'Nama', 'No. HP akun IB', 'Token', 'Kode aktivasi'],
                $baris->map(fn ($b) => [$b['nasabah'], $b['nama'], $b['no_hp'] ?? '-', $b['token'], $b['kode']])->all(),
            );

            $this->line(sprintf('Total: %d lembaga, %d akun IB, %d token, %d kode aktivasi',
                $baris->count(), $baris->whereNotNull('no_hp')->count(), $baris->sum('token'), $baris->sum('kode')));
            $this->newLine();
        }

        return $baris;
    }

    protected function laporanAutodebet(LembagaService $service): void
    {
        $baris = $service->autodebet();

        $this->components->twoColumnDetail('<options=bold>3. Autodebet milik lembaga</>', $baris->isEmpty() ? '<fg=green>tidak ada</>' : '');

        if ($baris->isEmpty()) {
            return;
        }

        $this->table(
            ['No. nasabah', 'Nama', 'Rekening tujuan', 'Rekening sumber', 'Nominal', 'Jadwal', 'Status'],
            $baris->map(fn ($b) => [$b['nasabah'], $b['nama'], $b['tujuan'], $b['sumber'] ?? '-', Money::format($b['nominal']), $b['jadwal'], $b['status']])->all(),
        );

        $this->line(sprintf('Total: %d autodebet', $baris->count()));
    }
}
