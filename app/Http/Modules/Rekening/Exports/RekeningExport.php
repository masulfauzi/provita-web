<?php

namespace App\Http\Modules\Rekening\Exports;

use App\Http\Modules\Nasabah\Models\Nasabah;
use App\Http\Modules\Rekening\Models\Rekening;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithCustomChunkSize;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use Maatwebsite\Excel\Events\BeforeSheet;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Shared\Date;

/**
 * Ekspor daftar rekening ke Excel: kop (bank, judul, waktu, filter), satu baris per rekening,
 * lalu baris total. Data dibaca per potongan (FromQuery + chunk) sehingga ribuan rekening
 * tidak dimuat sekaligus ke memori.
 *
 * Semua teks ditulis apa adanya sebagai teks (value binder): nomor rekening dan NIS/NISN tetap
 * dengan nol di depan, dan nama yang diawali "=" tidak dibaca Excel sebagai rumus.
 */
class RekeningExport extends DefaultValueBinder implements FromQuery, WithCustomChunkSize, WithCustomStartCell, WithCustomValueBinder, WithEvents, WithHeadings, WithMapping, WithStrictNullComparison, WithTitle
{
    /** Baris judul kolom; data mulai di baris berikutnya. */
    public const BARIS_JUDUL = 6;

    public const FORMAT_RUPIAH = '"Rp "#,##0.00;[Red]-"Rp "#,##0.00';

    public const FORMAT_TANGGAL = 'dd/mm/yyyy';

    protected int $jumlah = 0;

    protected string $total = '0.00';

    /**
     * @param  Builder<Rekening>  $query  kueri daftar rekening (pencarian + filter), lihat RekeningService::daftar()
     * @param  array{nama_bank: string, waktu: Carbon, petugas: string, filter: string}  $kop
     */
    public function __construct(protected Builder $query, protected array $kop) {}

    public function query(): Builder
    {
        return $this->query
            ->select(['id', 'nomor', 'nasabah_id', 'jenis_rekening_id', 'status', 'tanggal_buka', 'tanggal_tutup', 'saldo'])
            // Hanya kolom yang diekspor; NIK, alamat, No. HP, dll. tidak pernah dibaca.
            ->with(['nasabah:id,nomor,nama,jenis,nis,nisn,kelas', 'jenisRekening:id,nama']);
    }

    public function chunkSize(): int
    {
        return 500;
    }

    public function title(): string
    {
        return 'Data Rekening';
    }

    public function startCell(): string
    {
        return 'A'.self::BARIS_JUDUL;
    }

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return [
            'No', 'Nomor rekening', 'Jenis rekening', 'Nama nasabah', 'No. nasabah', 'Jenis nasabah',
            'NIS/NISN', 'Kelas', 'Status', 'Tanggal buka', 'Tanggal tutup', 'Saldo',
        ];
    }

    /**
     * @param  Rekening  $rekening
     * @return list<string|int|float|null>
     */
    public function map($rekening): array
    {
        $this->jumlah++;
        $this->total = Money::add($this->total, $rekening->saldo);

        $nasabah = $rekening->nasabah;
        $lembaga = $nasabah?->isLembaga() ?? false;

        return [
            $this->jumlah,
            $rekening->nomor,
            $rekening->jenisRekening?->nama,
            $nasabah?->nama,
            $nasabah?->nomor,
            $nasabah ? (Nasabah::JENIS[$nasabah->jenis] ?? $nasabah->jenis) : null,
            // Lembaga tidak punya identitas perorangan: kolom NIS/NISN dan kelas dikosongkan.
            $lembaga ? null : $this->nisNisn($nasabah),
            $lembaga ? null : ($nasabah?->kelas ?: null),
            $rekening->status === Rekening::AKTIF ? 'Aktif' : 'Ditutup',
            $rekening->tanggal_buka ? Date::dateTimeToExcel($rekening->tanggal_buka) : null,
            $rekening->tanggal_tutup ? Date::dateTimeToExcel($rekening->tanggal_tutup) : null,
            (float) $rekening->saldo,
        ];
    }

    /**
     * Teks selalu disimpan sebagai teks; angka dan tanggal (int/float) tetap angka.
     */
    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (is_string($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    /**
     * @return array<class-string, callable>
     */
    public function registerEvents(): array
    {
        return [
            BeforeSheet::class => function (BeforeSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $sheet->setCellValue('A1', $this->kop['nama_bank']);
                $sheet->setCellValue('A2', 'Data Rekening');
                $sheet->setCellValue('A3', 'Diekspor '.$this->kop['waktu']->translatedFormat('j F Y H.i').' '.$this->kop['waktu']->format('T').' oleh '.$this->kop['petugas']);
                $sheet->setCellValue('A4', 'Filter: '.$this->kop['filter']);
                $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
                $sheet->getStyle('A2')->getFont()->setBold(true)->setSize(12);
            },
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $judul = self::BARIS_JUDUL;
                $awal = $judul + 1;
                $akhir = $judul + $this->jumlah;
                $total = $akhir + 1;

                $sheet->setCellValue("A{$total}", 'Total');
                $sheet->setCellValueExplicit("B{$total}", $this->jumlah, DataType::TYPE_NUMERIC);
                $sheet->setCellValueExplicit("L{$total}", (float) $this->total, DataType::TYPE_NUMERIC);

                $sheet->getStyle("B{$total}")->getNumberFormat()->setFormatCode('#,##0 "rekening"');
                $sheet->getStyle("L{$awal}:L{$total}")->getNumberFormat()->setFormatCode(self::FORMAT_RUPIAH);
                $sheet->getStyle("J{$awal}:K{$total}")->getNumberFormat()->setFormatCode(self::FORMAT_TANGGAL);
                $sheet->getStyle("A{$judul}:L{$judul}")->getFont()->setBold(true);
                $sheet->getStyle("A{$total}:L{$total}")->getFont()->setBold(true);
                $sheet->getStyle("A{$total}:L{$total}")->getBorders()->getTop()->setBorderStyle('thin');

                $sheet->freezePane('A'.$awal);
                $sheet->setAutoFilter("A{$judul}:L".max($akhir, $judul));

                // Lebar tetap: ShouldAutoSize menghitung setiap sel dan lambat untuk ribuan baris.
                foreach (['A' => 6, 'B' => 18, 'C' => 22, 'D' => 32, 'E' => 13, 'F' => 13, 'G' => 22, 'H' => 12, 'I' => 9, 'J' => 13, 'K' => 13, 'L' => 20] as $kolom => $lebar) {
                    $sheet->getColumnDimension($kolom)->setWidth($lebar);
                }

                // Value binder PhpSpreadsheet bersifat global (statis); kembalikan ke bawaan agar
                // tidak terbawa ke impor/ekspor lain di proses yang sama.
                Cell::setValueBinder(new DefaultValueBinder);
            },
        ];
    }

    public function jumlah(): int
    {
        return $this->jumlah;
    }

    public function total(): string
    {
        return $this->total;
    }

    /**
     * "NIS / NISN" bila keduanya ada, salah satunya bila hanya satu, null bila kosong.
     */
    protected function nisNisn(?Nasabah $nasabah): ?string
    {
        $nilai = array_filter([$nasabah?->nis, $nasabah?->nisn], fn ($v) => filled($v));

        return $nilai === [] ? null : implode(' / ', $nilai);
    }
}
