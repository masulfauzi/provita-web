{{-- Slip kode aktivasi, 10 per halaman A4 untuk digunting. Tata letak dibuat sederhana (satu tabel
     per halaman, huruf bawaan PDF) agar ratusan slip tetap cepat dirender dompdf. --}}
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Kode aktivasi Internet Banking</title>
    <style>
        @page { margin: 10mm; }
        body { font-family: Helvetica, sans-serif; font-size: 8pt; color: #111827; margin: 0; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        table.lanjut { page-break-before: always; }
        td { width: 50%; height: 49mm; padding: 3mm 4mm 2mm; border: 1px dashed #6b7280; vertical-align: top; }
        td.kosong { border: none; }
        p { margin: 0; }
        .bank { font-size: 7.5pt; color: #4b5563; }
        .nama { font-size: 10.5pt; font-weight: bold; margin-top: 1.5mm; }
        .kode { font-family: Courier, monospace; font-size: 19pt; font-weight: bold; text-align: center; margin: 1.5mm 0; padding: 1mm 0; background: #f3f4f6; }
        .langkah { font-size: 7.5pt; line-height: 1.25; }
        .berlaku { font-weight: bold; margin-top: 1mm; }
    </style>
</head>
<body>
@foreach ($halaman as $isi)
    <table @class(['lanjut' => ! $loop->first])>
        @foreach ($isi->chunk(2) as $baris)
            <tr>
                @foreach ($baris as $s)
                    <td>
                        <p class="bank">{{ $namaBank }} &middot; Kode aktivasi Internet Banking</p>
                        <p class="nama">{{ \Illuminate\Support\Str::limit($s['nama'], 34) }}</p>
                        <p>{{ $s['kelas'] ? 'Kelas '.$s['kelas'].' · ' : '' }}{{ $s['label_identitas'] }} <b>{{ $s['identitas'] }}</b></p>
                        <p class="kode">{{ $s['kode'] }}</p>
                        <p class="langkah">
                            1. Buka aplikasi Internet Banking{{ $alamatIb ? " ({$alamatIb})" : '' }}, pilih Aktivasi.<br>
                            2. Isi {{ $s['label_identitas'] }}, nomor rekening (lihat buku tabungan), dan kode ini.<br>
                            3. Lengkapi data, lalu buat password. Login memakai No. HP.
                        </p>
                        <p class="berlaku">Berlaku sampai {{ $s['berlaku_sampai']->translatedFormat('j F Y') }}, sekali pakai. Jangan berikan ke orang lain.</p>
                    </td>
                @endforeach
                @if ($baris->count() === 1)
                    <td class="kosong"></td>
                @endif
            </tr>
        @endforeach
    </table>
@endforeach
</body>
</html>
