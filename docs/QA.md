# Skenario Uji (QA) Bank Provita

Dokumen ini berisi daftar uji manual untuk aplikasi Bank Mini SMK Negeri 2 Semarang (Bank Provita). Skenario disusun **berurutan**: data yang dibuat di satu bagian dipakai lagi di bagian berikutnya, dan angka saldo di bagian Laporan bergantung pada semua transaksi sebelumnya. Kerjakan dari atas ke bawah tanpa melompat, kecuali skenario yang ditandai *(opsional)*.

## Daftar isi

0. [Persiapan](#0-persiapan)
1. [Login & kata sandi](#1-login--kata-sandi)
2. [Pengaturan](#2-pengaturan)
3. [Pengguna](#3-pengguna)
4. [Jenis rekening](#4-jenis-rekening)
5. [Nasabah](#5-nasabah)
6. [Daftar siswa](#6-daftar-siswa)
7. [Sesi kas (buka)](#7-sesi-kas-buka)
8. [Buka rekening](#8-buka-rekening)
9. [Setor & tarik](#9-setor--tarik)
10. [Koreksi transaksi](#10-koreksi-transaksi)
11. [Tutup rekening & ekspor rekening](#11-tutup-rekening--ekspor-rekening)
12. [Cetak buku tabungan](#12-cetak-buku-tabungan)
13. [Penerimaan kas](#13-penerimaan-kas)
14. [Pengeluaran kas](#14-pengeluaran-kas)
15. [Pembatalan bukti kas](#15-pembatalan-bukti-kas)
16. [Bagan akun](#16-bagan-akun)
17. [Jurnal umum](#17-jurnal-umum)
18. [Laporan keuangan](#18-laporan-keuangan)
19. [Dashboard](#19-dashboard)
20. [Tutup sesi kas & laporan kas harian](#20-tutup-sesi-kas--laporan-kas-harian)
21. [Autodebet](#21-autodebet)
22. [Log aktivitas](#22-log-aktivitas)
23. [Hak akses per peran](#23-hak-akses-per-peran)
24. [Uji umum & ketahanan](#24-uji-umum--ketahanan)
25. [Komputer terdaftar](#25-komputer-terdaftar)
26. [Pinjaman](#26-pinjaman)
27. [Impor data sistem lama](#27-impor-data-sistem-lama)
28. [Akun Internet Banking (panel)](#28-akun-internet-banking-panel)
29. [Ringkasan hasil](#29-ringkasan-hasil)

---

## 0. Persiapan

### 0.1 Yang disiapkan developer

1. Database **baru dan kosong**, dibuat dengan `php artisan migrate:fresh --seed` lalu `php artisan permission:sync-modules --prune`.
2. Alamat aplikasi (URL) yang bisa dibuka tester.
3. Kata sandi akun bawaan **bendahara** dan **teller**.
4. *(Opsional)* Satu NISN siswa yang **benar-benar ada** di data siswa sekolah, untuk menguji pengisian otomatis dari API sekolah.

Tester sebaiknya memakai **dua browser berbeda** (misalnya Chrome dan Firefox) supaya bisa login sebagai dua pengguna sekaligus. Jangan memakai jendela penyamaran (incognito) untuk login teller: teller hanya bisa login dari browser yang sudah didaftarkan (lihat 0.6), dan pendaftaran di jendela penyamaran hilang begitu jendela ditutup.

### 0.2 Akun uji

| Username | Peran | Kata sandi | Keterangan |
| --- | --- | --- | --- |
| `bendahara` | bendahara | dari developer | Akun bawaan, semua menu |
| `teller` | teller | dari developer | Akun bawaan |
| `admin1` | admin | `Rahasia123` | Dibuat di skenario PGN-02 |
| `teller2` | teller | `Rahasia123` → `Baru12345` | Dibuat di PGN-03; kata sandi direset di PGN-07 |

### 0.3 Data uji yang akan dibuat

Semua transaksi dilakukan pada **satu tanggal transaksi**, yaitu tanggal hari pengujian (disebut **T**).

**Nasabah**

| No. nasabah | Nama | Jenis | NISN / NIP | Kelas | Dibuat di |
| --- | --- | --- | --- | --- | --- |
| NSB-000001 | Budi Santoso | Siswa | NISN `9999999901` | X TKJ 1 | NSB-03 |
| NSB-000002 | Citra Lestari | Siswa | NISN `9999999902` | XI AK 2 | NSB-05 |
| NSB-000003 | Dedi Pratama | Guru | NIP `198001012005011001` | – | NSB-08 |
| NSB-000004 | Eko Saputra | Karyawan | (kosong) | – | NSB-09 |
| NSB-000005 | Fajar Nugroho | Siswa | NISN `9999999905` | X TKJ 1 | NSB-10 (nanti dihapus) |
| NSB-000006 | (nama dari API) | Siswa | NISN asli dari sekolah | dari API | NSB-12 *(opsional)* |
| NSB-000007 (atau 000006 bila NSB-12 dilewati) | OSIS SMKN 2 Semarang | Lembaga | – (nomor rekening dari nomor nasabah) | – | NSB-19 |

> Bila NISN `99999999xx` ternyata ditemukan di data sekolah, ganti dengan angka lain berawalan `99999999` dan catat nomor penggantinya. Nomor rekening di bawah ikut berubah.

**Rekening dan saldo akhir yang diharapkan**

| Kode | Nomor rekening | Pemilik | Jenis | Setoran awal | Saldo akhir | Status akhir |
| --- | --- | --- | --- | --- | --- | --- |
| R1 | `9999999901` | Budi | Tabungan Pelajar | Rp 100.000 | **Rp 275.000** | Aktif |
| R2 | `29999999901` | Budi | Tabungan Pendidikan | Rp 50.000 | **Rp 50.000** | Aktif |
| R3 | `99999999011` | Budi | Tabungan Pelajar | Rp 20.000 | Rp 0 | Ditutup |
| R4 | `9999999902` | Citra | Tabungan Pelajar | Rp 30.000 | Rp 0 | Ditutup |
| R5 | `198001012005011001` | Dedi | Tabungan Pelajar | Rp 200.000 | **Rp 50.000** | Aktif |

**Pengaturan yang dipakai**

| Pengaturan | Nilai |
| --- | --- |
| Tanggal transaksi aktif | T (hari ini) |
| Modal awal sesi kas (diisi di SES-03) | Rp 1.000.000 |
| Teller piket sesi kas T | Budi Santoso & Citra Lestari |
| Setoran awal minimal | Rp 10.000 |
| Biaya administrasi penutupan | Rp 5.000 |
| Harga buku tabungan | Rp 15.000 |

### 0.4 Cara mengisi dokumen

- Kolom **Hasil**: isi ✅ bila sesuai harapan, ❌ bila tidak sesuai, ⏭️ bila dilewati.
- Kolom **Catatan**: untuk ❌, tulis apa yang terjadi, lampirkan screenshot, dan sebutkan ID skenarionya (misalnya "TRX-04: pesan tidak muncul").
- Teks dalam tanda kutip pada kolom harapan adalah **pesan yang harus muncul persis** (huruf besar-kecil dan tanda baca boleh diabaikan).
- Pesan sukses muncul sebagai kotak notifikasi hijau di pojok layar. Pesan gagal muncul merah, atau sebagai tulisan merah di bawah kolom isian.

### 0.6 Mendaftarkan browser uji (wajib sebelum bagian 1)

Akun teller hanya bisa login dari komputer (browser) yang didaftarkan bendahara. Lakukan langkah ini di **kedua** browser uji:

1. Login sebagai `bendahara`.
2. Buka menu **Sistem → Perangkat**.
3. Isi nama komputer: `PC Uji 1` untuk browser pertama, `PC Uji 2` untuk browser kedua. Klik **Daftarkan komputer ini**.
4. Pastikan muncul "Komputer ini terdaftar sebagai …", lalu klik avatar → **Keluar**.

Jika browser dihapus datanya (clear cookies/riwayat), teller tidak bisa login lagi di browser itu. Ulangi langkah di atas.

### 0.5 Perilaku yang memang begitu (bukan bug)

- Belum ada fitur **cetak struk setor/tarik**. Buku tabungan dicetak lewat tombol **Cetak buku** di halaman rekening (bagian 12); bila tidak ada printer buku tabungan, pilih "Simpan sebagai PDF" di dialog cetak browser.
- Pinjaman hanya untuk nasabah **guru/karyawan**, dicairkan dan diangsur **tunai** (tidak bisa dipotong dari tabungan), dan tanpa denda keterlambatan. Pencairan memerlukan **saldo kas pembukuan** yang cukup (seperti pengeluaran kas), bukan modal laci sesi kas.
- Belum ada saldo minimal mengendap: rekening boleh bersaldo Rp 0.
- Tanggal transaksi aktif yang **kosong** di Pengaturan berarti otomatis mengikuti tanggal hari ini. Isian tidak terisi sendiri dengan tanggal hari ini.
- Tidak ada akun admin bawaan. Akun admin dibuat sendiri di bagian 3.
- Setoran, penarikan, dan bukti kas tidak bisa diubah atau dihapus. Kesalahan diperbaiki dengan **koreksi** atau **pembatalan**, yang membuat transaksi pembalik.
- "Saldo kas hari ini" di Dashboard dan "saldo kas seharusnya" di Sesi kas berbeda dengan "Saldo kas" di Laporan keuangan. Dashboard dan Sesi kas memakai *modal awal sesi kas* (uang tunai di laci teller), sedangkan Laporan keuangan menghitung dari jurnal pembukuan.
- Teller hanya bisa login dari browser yang terdaftar di menu **Perangkat**; bendahara dan admin bisa login dari browser mana saja.
- Semua petugas (teller maupun bendahara) hanya bisa setor, tarik, koreksi, buka/tutup rekening, serta mencatat dan membatalkan penerimaan/pengeluaran kas selama **sesi kas** tanggal transaksi terbuka. Jurnal umum tidak terpengaruh.

---

## 1. Login & kata sandi

Gunakan akun `teller`.

| ID | Skenario & langkah | Hasil yang diharapkan | Hasil | Catatan |
| --- | --- | --- | --- | --- |
| AUTH-01 | Buka alamat aplikasi tanpa login. | Diarahkan ke halaman login. Ada tulisan "Bank Mini SMK Negeri 2 Semarang", kolom **Nama pengguna**, **Kata sandi**, kotak **Ingat saya**, dan tombol **Masuk**. | | |
| AUTH-02 | Klik **Masuk** dengan kedua kolom kosong. | Muncul pesan bahwa nama pengguna dan kata sandi wajib diisi. Tetap di halaman login. | | |
| AUTH-03 | Isi username `teller` dan kata sandi `salah123`, lalu klik **Masuk**. | "Nama pengguna atau kata sandi salah." Kolom kata sandi dikosongkan lagi. | | |
| AUTH-04 | Isi username `tidakada` dengan kata sandi apa saja. | "Nama pengguna atau kata sandi salah." (pesan sama, tidak membocorkan apakah username ada). | | |
| AUTH-05 | Klik ikon mata di kolom kata sandi. | Kata sandi tampil sebagai teks, lalu tersembunyi lagi bila diklik kembali. | | |
| AUTH-06 | Batas percobaan: dengan username `teller`, masukkan kata sandi salah **5 kali** berturut-turut, lalu coba ke-6 kali dengan kata sandi **benar**. | Percobaan ke-6 ditolak: "Terlalu banyak percobaan masuk. Silakan coba lagi dalam … detik." | | |
| AUTH-07 | Tunggu ±60 detik, lalu login dengan kata sandi benar. | Berhasil masuk ke **Dashboard**. | | |
| AUTH-08 | Perhatikan bagian atas aplikasi. | Nama pengguna, peran **teller**, tanggal transaksi aktif, dan tanda **Sesi kas belum dibuka** tampil. Menu di samping sesuai peran teller (lihat HAK-01). | | |
| AUTH-09 | Klik avatar/nama pengguna, lalu **Keluar**. | Kembali ke halaman login. | | |
| AUTH-10 | Setelah keluar, tekan tombol **Back** di browser, atau ketik langsung alamat `/dashboard`. | Tidak bisa melihat dashboard; diarahkan ke halaman login. | | |
| AUTH-11 | Login sebagai `teller` lalu buka alamat `/login`. | Langsung diarahkan ke Dashboard (sudah login). | | |
| AUTH-12 | Ganti kata sandi: menu avatar → **Ganti kata sandi**. Isi kata sandi saat ini salah, lalu simpan. | "Kata sandi salah." | | |
| AUTH-13 | Isi kata sandi saat ini benar, kata sandi baru `Teller2026`, konfirmasi `Teller2027`. | "Konfirmasi kata sandi baru tidak cocok." | | |
| AUTH-14 | Isi kata sandi baru `abc12` (kurang dari 8 karakter) dengan konfirmasi yang sama. | Pesan kata sandi baru minimal 8 karakter. | | |
| AUTH-15 | Isi kata sandi saat ini benar, kata sandi baru `Teller2026` dan konfirmasi `Teller2026`. | "Kata sandi berhasil diganti." | | |
| AUTH-16 | Keluar, login dengan kata sandi **lama**. Lalu login dengan `Teller2026`. | Kata sandi lama ditolak; kata sandi baru berhasil. **Mulai sekarang gunakan `Teller2026` untuk teller.** | | |
| AUTH-17 | Klik tombol mode gelap/terang di bagian atas. | Tampilan berganti gelap/terang dan tetap terbaca. Setelah halaman dimuat ulang, pilihan tetap. | | |
| AUTH-18 | **Ingat saya:** keluar, lalu login dengan mencentang **Ingat saya**. Tutup browser sepenuhnya, lalu buka lagi alamat aplikasi. | Langsung masuk tanpa diminta login. | | |

---

## 2. Pengaturan

Login sebagai `bendahara`. Menu **Sistem → Pengaturan**.

| ID | Skenario & langkah | Hasil yang diharapkan | Hasil | Catatan |
| --- | --- | --- | --- | --- |
| SET-01 | Buka halaman Pengaturan. | Ada 3 kartu: **Operasional harian**, **Keuangan**, **Umum**, masing-masing dengan tombol **Simpan** sendiri. | | |
| SET-02 | Kartu Umum: isi Nama bank `Bank Provita`, Nama sekolah `SMK Negeri 2 Semarang`, Alamat sekolah `Jl. Dr. Cipto 121A, Semarang`, Nama kepala sekolah `Drs. Contoh Kepala, M.Pd.`. Klik Simpan. | "Pengaturan berhasil disimpan." Nilai tetap setelah halaman dimuat ulang. | | |
| SET-03 | Kartu Keuangan: isi Suku bunga tabungan per tahun `150`, lalu Simpan. | Muncul pesan error di bawah kolom suku bunga (maksimal 100). Tidak tersimpan. | | |
| SET-04 | Kartu Keuangan: isi Biaya administrasi penutupan `-5000`, lalu Simpan. | Ditolak (tidak boleh negatif); bila kolom tidak bisa diisi minus, tandai ✅. | | |
| SET-05 | Kartu Keuangan: isi Suku bunga `0`, Setoran awal minimal `10.000`, Biaya administrasi penutupan `5.000`, Harga buku tabungan `15.000`, Bunga minimal `0`. Simpan. | "Pengaturan berhasil disimpan." | | |
| SET-06 | Kartu Operasional harian: isi Tanggal transaksi aktif = **T (hari ini)**. Simpan. | "Pengaturan berhasil disimpan." Tanggal transaksi di bagian atas aplikasi menampilkan tanggal T. Tidak ada lagi isian Uang modal (modal diisi saat membuka sesi kas). | | |
| SET-07 | Kosongkan Tanggal transaksi aktif (tombol **Bersihkan** di kalender), lalu Simpan. Muat ulang halaman. | "Pengaturan berhasil disimpan." Isian tetap **kosong** dengan tulisan samar "Kosong = mengikuti tanggal hari ini"; tanggal di bagian atas aplikasi menampilkan hari ini. Isi lagi dengan T lalu Simpan. | | |

---

## 3. Pengguna

Login sebagai `bendahara`. Menu **Sistem → Pengguna**.

| ID | Skenario & langkah | Hasil yang diharapkan | Hasil | Catatan |
| --- | --- | --- | --- | --- |
| PGN-01 | Buka halaman Pengguna. | Tampil `bendahara` dan `teller` dengan kolom Username, Nama, Peran, Status, Login terakhir. Login terakhir terisi. | | |
| PGN-02 | Klik **Tambah pengguna**. Isi Username `admin1`, Nama lengkap `Admin Satu`, Email `admin1@contoh.sch.id`, Peran **admin**, Kata sandi dan Ulangi kata sandi `Rahasia123`. Simpan. | "Pengguna berhasil ditambahkan." `admin1` muncul di daftar dengan peran admin, status aktif. | | |
| PGN-03 | Tambah pengguna `teller2`, nama `Teller Dua`, email kosong, peran **teller**, kata sandi `Rahasia123`. | "Pengguna berhasil ditambahkan." | | |
| PGN-04 | Validasi: coba tambah pengguna dengan masing-masing isian berikut (satu per satu):<br>a. Username `ab` (2 huruf)<br>b. Username `budi santoso` (ada spasi)<br>c. Username `teller2` (sudah ada)<br>d. Email `admin1@contoh.sch.id` (sudah dipakai)<br>e. Peran tidak dipilih<br>f. Ulangi kata sandi berbeda<br>g. Kata sandi `abc` | Setiap percobaan ditolak dengan pesan merah di kolom yang salah:<br>a. minimal 3 karakter<br>b. hanya huruf, angka, strip, garis bawah<br>c. nama pengguna sudah digunakan<br>d. email sudah digunakan<br>e. peran wajib diisi<br>f. konfirmasi kata sandi tidak cocok<br>g. minimal 8 karakter | | |
| PGN-05 | Ketik `dua` di kotak cari; lalu kosongkan dan pilih filter peran **admin**. | Pencarian hanya menampilkan `teller2`. Filter admin hanya menampilkan `admin1`. | | |
| PGN-06 | Buka **Ubah** pada `teller2`. Ubah nama menjadi `Teller Kedua`, simpan. | "Pengguna berhasil diperbarui." Kolom username tidak bisa diubah. | | |
| PGN-07 | Di halaman ubah `teller2`, klik **Reset kata sandi**, isi `Baru12345` dua kali, simpan. | "Kata sandi teller2 berhasil direset." | | |
| PGN-08 | Di browser kedua, login sebagai `teller2` dengan `Rahasia123`, lalu dengan `Baru12345`. | Kata sandi lama ditolak; kata sandi baru berhasil. | | |
| PGN-09 | **Nonaktifkan pengguna:** sebagai bendahara, buka ubah `teller2`, klik **Nonaktifkan**. | Muncul konfirmasi "teller2 tidak akan bisa login sampai diaktifkan kembali. Lanjutkan?". Setelah dikonfirmasi: "Pengguna teller2 dinonaktifkan." Status di daftar berubah nonaktif. | | |
| PGN-10 | Di browser kedua (yang tadi login sebagai `teller2`), klik menu apa saja. | Sesi berakhir; diarahkan ke halaman login. | | |
| PGN-11 | Login sebagai `teller2` dengan `Baru12345`. | "Akun Anda dinonaktifkan. Hubungi bendahara." | | |
| PGN-12 | Sebagai bendahara, klik **Aktifkan** pada `teller2`. Login lagi sebagai `teller2`. | "Pengguna teller2 diaktifkan." Login berhasil. | | |
| PGN-13 | **Uji potensi bug "Ingat saya":** di browser kedua, keluar lalu login sebagai `teller2` dengan mencentang **Ingat saya**. Sebagai bendahara, nonaktifkan `teller2`. Di browser kedua, tutup browser sepenuhnya lalu buka lagi alamat aplikasi. Setelah itu, aktifkan kembali `teller2`. | Harus diminta login lagi, dan login ditolak karena akun nonaktif. **Bila `teller2` ternyata langsung masuk, catat sebagai bug.** | | |
| PGN-14 | Sebagai bendahara, buka ubah akun **bendahara sendiri**. | Tombol Nonaktifkan **tidak ada** untuk akun sendiri. | | |
| PGN-15 | Ubah peran `teller2` menjadi teller **dan** admin, simpan. Login ulang sebagai `teller2`. Lalu kembalikan perannya menjadi teller saja. | Selama berperan ganda, menu `teller2` = gabungan menu teller dan admin (ada menu Pengguna). Setelah dikembalikan, menu Pengguna hilang. | | |

---

## 4. Jenis rekening

Login sebagai `bendahara`. Menu **Data Master → Jenis Rekening**.

| ID | Skenario & langkah | Hasil yang diharapkan | Hasil | Catatan |
| --- | --- | --- | --- | --- |
| JRK-01 | Buka halaman Jenis Rekening. | Ada 4 jenis bawaan, semuanya aktif: **Tabungan Pelajar** (kode `tabungan`, prefix kosong dengan tanda **Rekening utama**), **Tabungan Wisata** (`wisata`, prefix 41), **Tabungan Wisuda** (`wisuda`, prefix 42), dan **Tabungan Foto Katalog** (`foto_katalog`, prefix 43). | | |
| JRK-02 | Klik **Tambah jenis**. Isi Nama jenis `Tabungan Pendidikan`, Kode `tabungan_pendidikan`, Prefix `2`, Keterangan `Tabungan biaya sekolah`. Simpan. | "Jenis rekening Tabungan Pendidikan ditambahkan." Kolom Contoh nomor diawali angka 2. | | |
| JRK-03 | Validasi kode: tambah jenis dengan Kode `Tabungan Qurban` (huruf besar dan spasi). | "Kode hanya boleh huruf kecil, angka, dan garis bawah, diawali huruf." | | |
| JRK-04 | Validasi prefix: coba Prefix `A1`, lalu Prefix `123456`. | Keduanya ditolak: "Prefix hanya boleh angka (1–5 digit), mis. 2." | | |
| JRK-05 | Tambah jenis `Tabungan Qurban`, kode `tabungan_qurban`, **prefix dikosongkan**. | "Rekening utama (tanpa prefix) sudah ada: Tabungan Pelajar. Isi prefix angka." | | |
| JRK-06 | Duplikat: tambah jenis dengan nama `Tabungan Pendidikan`, lalu dengan kode `tabungan_pendidikan`, lalu dengan prefix `2`. | Ketiganya ditolak dengan pesan "sudah digunakan" pada kolom yang sama. | | |
| JRK-07 | Tambah jenis `Tabungan Qurban`, kode `tabungan_qurban`, prefix `3`. | "Jenis rekening Tabungan Qurban ditambahkan." | | |
| JRK-08 | Klik ubah pada `Tabungan Qurban`. Ubah keterangan menjadi `Untuk qurban Iduladha`, simpan. | Kolom Kode tidak bisa diubah (abu-abu). Perubahan tersimpan: "…diperbarui." | | |
| JRK-09 | Klik **Nonaktifkan** pada `Tabungan Qurban`. | "…dinonaktifkan; tidak bisa dipilih saat membuka rekening." Status nonaktif. (Pemeriksaan di form buka rekening dilakukan di REK-02.) | | |
| JRK-10 | Klik **Hapus** pada `Tabungan Qurban` dan konfirmasi. | Jenis terhapus dari daftar. | | |

---

## 5. Nasabah

Login sebagai `teller` (kata sandi `Teller2026`). Menu **Data Master → Nasabah**.

| ID | Skenario & langkah | Hasil yang diharapkan | Hasil | Catatan |
| --- | --- | --- | --- | --- |
| NSB-01 | Klik **Tambah nasabah**, pilih jenis **Siswa**. | Hanya tampil kolom NISN dan tombol **Periksa**, dengan petunjuk untuk memasukkan NISN lalu klik Periksa. Kolom lain belum tampil dan tombol simpan tidak aktif. | | |
| NSB-02 | Ketik NISN `12345` lalu klik **Periksa**. | "NISN harus 10 digit angka." | | |
| NSB-03 | **NISN tidak ditemukan:** ketik `9999999901`, tekan **Enter**. | "NISN tidak ditemukan di data siswa sekolah. Isi data secara manual." Kolom lain kini tampil dan kosong. | | |
| NSB-04 | Isi Nama lengkap `Budi Santoso`, NIS `24001`, Jenis kelamin Laki-laki, Kelas `x  tkj 1` (huruf kecil, dua spasi), Tempat lahir `Semarang`, Tanggal lahir `15/05/2009`, Nomor HP `0812-3456-7890`, Email `Budi@Contoh.com`, Nama orang tua `Sutrisno`, Alamat `Jl. Pandanaran 1`. Simpan. | "Nasabah Budi Santoso terdaftar dengan nomor NSB-000001." Halaman detail tampil dengan Kelas `X TKJ 1` dan email `budi@contoh.com` (huruf kecil). | | |
| NSB-05 | Tambah siswa lagi: NISN `9999999902` → Periksa (tidak ditemukan), Nama `Citra Lestari`, Perempuan, Kelas `XI AK 2`, NIK `3374010101090002`. Simpan. | "Nasabah Citra Lestari terdaftar dengan nomor NSB-000002." | | |
| NSB-06 | **NISN sudah terdaftar:** tambah siswa, NISN `9999999901` → Periksa. | "NISN ini sudah terdaftar sebagai nasabah Budi Santoso (NSB-000001)." dengan tautan; klik tautan membuka detail Budi. Form tidak bisa disimpan. | | |
| NSB-07 | **Validasi isian:** tambah siswa NISN `9999999903` → Periksa, lalu coba simpan dengan (satu per satu):<br>a. Nama kosong<br>b. NIK `12345`<br>c. NIK `3374010101090002` (milik Citra)<br>d. Nomor HP `08abc`<br>e. Tanggal lahir besok (atau ketik manual)<br>f. Email `budi@` | Setiap percobaan ditolak dengan pesan merah:<br>a. nama wajib diisi<br>b. "NIK harus 16 digit angka."<br>c. NIK sudah digunakan<br>d. format nomor HP tidak valid<br>e. tanggal lahir harus sebelum hari ini (atau tanggal masa depan tidak bisa dipilih)<br>f. email tidak valid<br>Batalkan form ini (jangan disimpan). | | |
| NSB-08 | Tambah **Guru**: pilih jenis Guru. | Kolom NISN, Kelas, dan Nama orang tua **tidak tampil**. Kolom NIS berlabel **NIP / No. pegawai**. Form langsung bisa diisi tanpa periksa NISN. | | |
| NSB-08a | Isi Nama `Dedi Pratama`, NIP `198001012005011001`, Laki-laki. Simpan. | "Nasabah Dedi Pratama terdaftar dengan nomor NSB-000003." | | |
| NSB-09 | Tambah **Karyawan**: Nama `Eko Saputra`, Laki-laki, **NIP dikosongkan**. Simpan. | "Nasabah Eko Saputra terdaftar dengan nomor NSB-000004." | | |
| NSB-10 | Tambah siswa: NISN `9999999905` → Periksa, Nama `Fajar Nugroho`, Laki-laki, Kelas `X TKJ 1`. Simpan. | "…terdaftar dengan nomor NSB-000005." | | |
| NSB-11 | Ganti NISN setelah diperiksa: tambah siswa, NISN `9999999906` → Periksa, isi Nama `Coba`, lalu ubah kolom NISN menjadi `9999999907`. | Kolom lain tersembunyi lagi sampai NISN diperiksa ulang. Batalkan form ini. | | |
| NSB-12 | *(Opsional, perlu NISN asli dan internet)* **NISN ditemukan:** tambah siswa, ketik NISN asli dari sekolah → Periksa. | "Data siswa ditemukan dan sudah diisikan. Lengkapi data lain yang masih kosong." Nama, NIS, kelas, dll. terisi otomatis dari data sekolah. Simpan → nomor NSB-000006. | | |
| NSB-13 | *(Opsional, dibantu developer)* **API sekolah tidak bisa dihubungi:** developer mematikan akses ke API, lalu periksa NISN `9999999908`. | Pesan peringatan berisi "API data siswa tidak dapat dihubungi. Isi data secara manual." Form tetap bisa diisi manual. Batalkan form. | | |
| NSB-14 | **Ubah nasabah:** buka Budi → **Ubah**, ganti Nomor HP menjadi `081299990000`. Simpan. | "Data nasabah berhasil diperbarui." Pada form ubah, NISN tidak wajib diperiksa ulang. | | |
| NSB-15 | **Cari & filter** di daftar nasabah: <br>a. Cari `budi` <br>b. Cari `NSB-000003` <br>c. Cari `9999999902` <br>d. Filter jenis **Guru** <br>e. Filter kelas **X TKJ 1** | a. Budi <br>b. Dedi <br>c. Citra <br>d. Dedi saja <br>e. Budi dan Fajar | | |
| NSB-16 | Sebagai teller, buka detail Fajar. | Tombol **Nonaktifkan** dan **Hapus** **tidak tampil** untuk teller. | | |
| NSB-17 | Login sebagai `bendahara`. Buka Fajar → **Nonaktifkan**. | Konfirmasi "Nasabah Fajar Nugroho tidak akan bisa bertransaksi sampai diaktifkan kembali. Lanjutkan?" → "Nasabah Fajar Nugroho dinonaktifkan." Tombol **Buka rekening** tidak tampil di detail Fajar. | | |
| NSB-18 | Filter status **nonaktif** di daftar nasabah. | Hanya Fajar. | | |
| NSB-19 | **Lembaga:** login `teller`, tambah nasabah, pilih jenis **Lembaga**. Isi Nama lembaga `OSIS SMKN 2 Semarang`, Nomor HP `081234567890`. Simpan. Lalu filter jenis **Lembaga** di daftar nasabah. | Setelah memilih Lembaga, isian NIS/NIP, NIK, Jenis kelamin, Tempat/Tanggal lahir **hilang**; label menjadi "Nama lembaga" dengan info "Nomor rekening lembaga dibuat otomatis dari nomor nasabah." Tersimpan dengan nomor NSB berikutnya. Detail nasabah tidak menampilkan baris identitas pribadi. Filter Lembaga hanya menampilkan OSIS. | | |

---

## 6. Daftar siswa

Login sebagai `teller`. Menu **Data Master → Daftar siswa**. Data diambil langsung dari sistem data siswa sekolah, jadi skenario bertanda *(perlu internet)* butuh koneksi ke apps.smkn2semarang.sch.id.

| ID | Skenario & langkah | Hasil yang diharapkan | Hasil | Catatan |
| --- | --- | --- | --- | --- |
| SIS-01 | Buka Daftar siswa. | Kotak **Nama siswa**, tombol **Cari**, dan petunjuk "Masukkan nama siswa lalu klik Cari…". | | |
| SIS-02 | Ketik `bu` (2 huruf). | Tombol **Cari** tidak aktif. | | |
| SIS-03 | *(perlu internet)* Ketik `budi`, tekan Enter. | Muncul "N siswa ditemukan untuk "budi"." dan tabel No, Nama, NIS, NISN, Kelas, Status nasabah. Siswa yang belum menjadi nasabah punya tombol **Daftarkan**. | | |
| SIS-04 | *(perlu internet)* Cari `zzqqxx`. | "Tidak ada siswa dengan nama "zzqqxx"." | | |
| SIS-05 | *(perlu internet, opsional bila NSB-12 dikerjakan)* Cari nama siswa yang didaftarkan di NSB-12. | Barisnya bertanda **Sudah nasabah** dengan nomor NSB-000006 yang bisa diklik ke detail nasabah; tidak ada tombol Daftarkan. | | |
| SIS-06 | *(perlu internet)* Klik **Daftarkan** pada salah satu hasil SIS-03. | Form **Tambah nasabah** terbuka dengan jenis Siswa, NISN terisi, dan langsung diperiksa: "Data siswa ditemukan dan sudah diisikan…". Nama, NIS, kelas terisi otomatis. **Klik Batal, jangan disimpan** (agar nomor nasabah di bagian berikutnya tidak bergeser). | | |
| SIS-07 | *(perlu internet)* Login `admin1`, buka Daftar siswa, cari `budi`. | Menu tampil dan pencarian berjalan. Tidak ada tombol Daftarkan; kolom status berisi "Belum nasabah". | | |
| SIS-08 | *(opsional, dibantu developer)* Developer memutus akses ke API, lalu cari `budi`. | Peringatan "API data siswa tidak dapat dihubungi. Coba lagi beberapa saat lagi." Halaman tidak error. | | |

---

## 7. Sesi kas (buka)

Login sebagai `teller`. Menu **Kas → Sesi kas**. Sesi kas harus dibuka sebelum teller bisa membuka rekening dan bertransaksi.

| ID | Skenario & langkah | Hasil yang diharapkan | Hasil | Catatan |
| --- | --- | --- | --- | --- |
| SES-01 | Buka Sesi kas. | Tanggal T dengan tanda **Belum dibuka**, isian **Teller piket** dan **Modal awal**, tombol **Buka sesi**. Riwayat sesi: "Belum ada sesi kas." Di bagian atas tampil tanda **Sesi kas belum dibuka**. | | |
| SES-02 | **Transaksi tanpa sesi:** buka detail Budi → **Buka rekening**, jenis Tabungan Pelajar, setoran awal `100.000`, simpan. Lalu buka **Kas → Penerimaan kas**, kategori Pendapatan penjualan buku tabungan, simpan. Ulangi buka rekening Budi sebagai `bendahara`. | Ketiganya ditolak (bendahara juga): "Sesi kas tanggal <T> belum dibuka. Buka sesi kas terlebih dahulu." Rekening tidak dibuat; penerimaan kas tidak tercatat. | | |
| SES-02a | **Validasi teller piket:** isi Modal awal `1.000.000` tanpa memilih teller piket. Lalu ketik `Dedi` di kolom Teller piket. | Tombol **Buka sesi** tidak aktif selama teller piket kosong. Dedi Pratama (guru) **tidak** muncul di pilihan; hanya siswa aktif yang bisa dipilih. | | |
| SES-03 | Pilih teller piket **Budi Santoso** dan **Citra Lestari** (ketik nama, pilih dari daftar). Modal awal `1.000.000`, klik **Buka sesi**. Catat jamnya. | "Sesi kas <T> dibuka dengan modal awal Rp 1.000.000. Teller piket: Budi Santoso, Citra Lestari (hadir pukul HH.MM)." Jam sama dengan jam saat tombol diklik. Kartu sesi menampilkan kedua siswa beserta kelas dan "hadir HH.MM". Tanda berubah **Terbuka**. Ringkasan: Modal awal Rp 1.000.000, Pemasukan Rp 0, Pengeluaran Rp 0, **Saldo kas seharusnya Rp 1.000.000**. Bagian atas: **Sesi kas terbuka**. | | |
| SES-04 | Periksa Riwayat sesi. | Satu baris tanggal T, modal Rp 1.000.000, selisih bertanda **Terbuka**, kolom Teller piket "Budi Santoso, Citra Lestari" (buka: Teller). | | |
| SES-05 | Buka Dashboard. | Kartu Saldo kas hari ini Rp 1.000.000 dengan catatan "Modal sesi Rp 1.000.000 + mutasi kas Rp 0". | | |
| SES-06 | Login `bendahara`, buka Sesi kas. | Bendahara melihat sesi yang sama (satu sesi per hari untuk semua petugas) dan kini bisa bertransaksi. | | |

---

## 8. Buka rekening

Login sebagai `teller`. Menu **Tabungan → Rekening** (atau tombol **Buka rekening** di halaman nasabah).

| ID | Skenario & langkah | Hasil yang diharapkan | Hasil | Catatan |
| --- | --- | --- | --- | --- |
| REK-01 | Buka detail nasabah Budi → klik **Buka rekening**. | Form Buka rekening tampil dengan Budi sudah terpilih. Setoran awal terisi Rp 10.000 dengan petunjuk "Minimal Rp 10.000 · sepuluh ribu rupiah". | | |
| REK-02 | Buka daftar pilihan **Jenis rekening**. | Ada **Tabungan Pelajar** (paling atas), **Tabungan Pendidikan**, **Tabungan Wisata**, **Tabungan Wisuda**, dan **Tabungan Foto Katalog**. Tabungan Qurban yang sudah dihapus tidak ada. | | |
| REK-03 | Pilih Tabungan Pelajar, isi Setoran awal `5.000`, simpan. | "Setoran awal minimal Rp 10.000." Rekening tidak dibuat. | | |
| REK-04 | **R1:** Budi, Tabungan Pelajar, Setoran awal `100.000`. Simpan. | "Rekening 9999999901 dibuka dengan setoran awal Rp 100.000." Halaman buku tabungan tampil, saldo Rp 100.000. | | |
| REK-05 | Periksa tabel mutasi R1. | Satu baris: tanggal T, jenis setor, keterangan "Setoran awal", Kredit Rp 100.000, Saldo Rp 100.000, Petugas Teller. | | |
| REK-06 | **R2 (ber-prefix):** buka rekening Budi, jenis **Tabungan Pendidikan**, setoran awal `50.000`. | "Rekening 29999999901 dibuka dengan setoran awal Rp 50.000." | | |
| REK-07 | **R3 (nomor bentrok):** buka rekening Budi lagi, jenis **Tabungan Pelajar**, setoran awal `20.000`. | "Rekening 99999999011 dibuka…" (nomor NISN + akhiran 1 karena 9999999901 sudah dipakai). | | |
| REK-08 | **R4:** Citra, Tabungan Pelajar, setoran awal `30.000`. | "Rekening 9999999902 dibuka dengan setoran awal Rp 30.000." | | |
| REK-09 | **R5 (guru):** Dedi, Tabungan Pelajar, setoran awal `200.000`. | "Rekening 198001012005011001 dibuka…" (nomor dari NIP). | | |
| REK-10 | **Tanpa NIP:** Eko, Tabungan Pelajar, setoran awal `10.000`. | "Lengkapi NIP / No. pegawai Eko Saputra terlebih dahulu; nomor rekening dibuat dari NIP." Rekening tidak dibuat. | | |
| REK-11 | **Nasabah nonaktif:** di form Buka rekening, ketik `Fajar` di kolom nasabah. | Fajar tidak muncul di pilihan. | | |
| REK-12 | Ketik di alamat browser `/rekening/create?nasabah=` diikuti ID Fajar (salin dari alamat halaman detail Fajar). | Muncul peringatan "Nasabah Fajar Nugroho tidak aktif sehingga tidak dapat dibukakan rekening." | | |
| REK-13 | Daftar rekening: cari `Budi`, lalu filter jenis **Tabungan Pendidikan**. | Pencarian: 3 rekening Budi (R1, R2, R3). Filter: hanya R2. | | |
| REK-14 | Buka halaman detail Budi. | Tabel rekening berisi R1, R2, R3 dengan saldo Rp 100.000, Rp 50.000, Rp 20.000. | | |
| REK-15 | Login `bendahara`. Buka detail Budi → **Hapus**. | Ditolak: "Nasabah sudah memiliki rekening sehingga tidak bisa dihapus. Gunakan Nonaktifkan." | | |
| REK-16 | Sebagai bendahara, buka **Jenis Rekening**. | **Tabungan Pelajar** dan **Tabungan Pendidikan** tidak punya tombol Hapus (sudah dipakai rekening). Jumlah rekening: Tabungan Pelajar 4, Tabungan Pendidikan 1; Wisata, Wisuda, dan Foto Katalog 0 (tombol Hapus tampil). | | |
| REK-17 | Sebagai bendahara, buka Fajar → **Hapus** dan konfirmasi. | "Nasabah berhasil dihapus." Fajar hilang dari daftar. | | |

---

## 9. Setor & tarik

Login sebagai `teller`. Menu **Tabungan → Setor / Tarik**.

| ID | Skenario & langkah | Hasil yang diharapkan | Hasil | Catatan |
| --- | --- | --- | --- | --- |
| TRX-01 | Buka halaman Setor / Tarik. | Ada pilihan **Setoran** dan **Penarikan**, kolom cari rekening, nominal, keterangan. Tombol simpan tidak aktif selama rekening atau nominal kosong. | | |
| TRX-02 | Cari rekening dengan: `budi`, `24001` (NIS), `9999999901` (NISN), `NSB-000003`. | Hasil menampilkan nama, nomor rekening, kelas, dan saldo. NIS/NISN Budi memunculkan R1, R2, R3. | | |
| TRX-03 | **Setor R1:** pilih R1, Setoran, nominal `250.000`, keterangan `Tabungan bulanan`. | Di bawah nominal muncul terbilang "dua ratus lima puluh ribu rupiah". | | |
| TRX-04 | Klik **Simpan setoran**. | Muncul konfirmasi "Setoran Rp 250.000 untuk rekening 9999999901 a.n. Budi Santoso?". Klik Batal → tidak ada yang tersimpan. | | |
| TRX-05 | Ulangi simpan, lalu konfirmasi. | "Setoran Rp 250.000 berhasil. Saldo sekarang Rp 350.000." Diarahkan ke buku tabungan R1. | | |
| TRX-06 | **Tarik R1:** dari buku tabungan R1 klik **Tarik**, nominal `75.000`, simpan dan konfirmasi. | "Penarikan Rp 75.000 berhasil. Saldo sekarang Rp 275.000." | | |
| TRX-07 | **Tarik melebihi saldo:** tarik R1 `1.000.000`. | "Saldo tidak cukup. Saldo Rp 275.000, penarikan Rp 1.000.000." Saldo tetap Rp 275.000. | | |
| TRX-08 | **Nominal tidak valid:** coba nominal `0`, lalu kosong. | Tombol simpan tidak aktif atau muncul pesan nominal harus lebih dari 0. Tidak ada transaksi tercatat. | | |
| TRX-09 | **Tarik habis:** tarik R4 (Citra) `30.000`. | "Penarikan Rp 30.000 berhasil. Saldo sekarang Rp 0." | | |
| TRX-10 | Setor R4 `40.000`. | "…Saldo sekarang Rp 40.000." | | |
| TRX-11 | Tarik R4 `37.000`. | "…Saldo sekarang Rp 3.000." | | |
| TRX-12 | Setor R5 (Dedi) `100.000`, lalu tarik R5 `250.000`. | Saldo R5 menjadi Rp 300.000, lalu Rp 50.000. | | |
| TRX-13 | **Salah input (untuk dikoreksi di bagian 10):** setor R1 `10.000`, keterangan `Salah input`. | "…Saldo sekarang Rp 285.000." | | |
| TRX-14 | Buka buku tabungan R1. | Urutan mutasi (terbaru di atas): Setoran 10.000 (saldo 285.000), Tarik 75.000 (275.000), Setor 250.000 (350.000), Setoran awal 100.000 (100.000). Semua bertanggal T, petugas Teller. Kolom koreksi **tidak tampil** untuk teller. | | |

---

## 10. Koreksi transaksi

Login sebagai `bendahara`.

| ID | Skenario & langkah | Hasil yang diharapkan | Hasil | Catatan |
| --- | --- | --- | --- | --- |
| KOR-01 | Buka buku tabungan R1. | Setiap baris punya tombol **Koreksi**. | | |
| KOR-02 | Klik Koreksi pada setoran Rp 10.000 "Salah input". Kosongkan alasan lalu klik **Buat pembalik**. | Ditolak: alasan koreksi wajib diisi. | | |
| KOR-03 | Isi Alasan koreksi `Nominal seharusnya tidak disetor`, klik **Buat pembalik**. | "Transaksi pembalik berhasil dicatat." Muncul baris baru jenis pembalik, Debit Rp 10.000, keterangan "Koreksi: Nominal seharusnya tidak disetor", saldo Rp 275.000. Baris setoran asal bertanda **Dikoreksi**. | | |
| KOR-04 | Periksa baris yang sudah dikoreksi dan baris pembalik. | Keduanya **tidak** punya tombol Koreksi lagi. | | |
| KOR-05 | **Koreksi ditolak karena saldo kurang:** buka buku tabungan R5 (saldo Rp 50.000). Koreksi baris **setoran Rp 100.000** dengan alasan `Uji`. | "Saldo tidak cukup. Saldo Rp 50.000, penarikan Rp 100.000." Saldo R5 tetap Rp 50.000. | | |
| KOR-06 | Login `teller`, buka buku tabungan R1. | Kolom/tombol Koreksi tidak tampil. Saldo R1 Rp 275.000. | | |

---

## 11. Tutup rekening & ekspor rekening

Login sebagai `teller`.

| ID | Skenario & langkah | Hasil yang diharapkan | Hasil | Catatan |
| --- | --- | --- | --- | --- |
| TUP-01 | Buka buku tabungan R3 (`99999999011`, saldo Rp 20.000), klik **Tutup rekening**. | Konfirmasi: "Saldo Rp 20.000 dipotong biaya administrasi Rp 5.000. Uang yang diserahkan ke nasabah: Rp 15.000. Rekening tidak bisa dipakai lagi. Lanjutkan?" | | |
| TUP-02 | Konfirmasi tutup. | "Rekening 99999999011 ditutup. Uang yang diserahkan ke nasabah: Rp 15.000 (biaya administrasi Rp 5.000)." | | |
| TUP-03 | Periksa buku tabungan R3. | Ada baris "Biaya administrasi penutupan" Rp 5.000 dan "Penutupan rekening" Rp 15.000; saldo akhir Rp 0. Status **Ditutup**. Tombol Setor, Tarik, dan Tutup rekening hilang. | | |
| TUP-04 | **Saldo lebih kecil dari biaya:** tutup R4 (Citra, saldo Rp 3.000). | Konfirmasi menyebut biaya Rp 3.000 dan uang diserahkan Rp 0. Setelah dikonfirmasi: "Rekening 9999999902 ditutup. Uang yang diserahkan ke nasabah: Rp 0 (biaya administrasi Rp 3.000)." | | |
| TUP-05 | Di Setor / Tarik, cari `9999999902` dan `99999999011`. | Rekening yang ditutup tidak muncul di pencarian. | | |
| TUP-06 | Daftar rekening, filter status **Ditutup**. | R3 dan R4. | | |
| TUP-07 | Login `bendahara`, buka buku tabungan R4. | Tidak ada tombol Koreksi (rekening sudah ditutup). | | |
| TUP-08 | Buka **Data Master → Nasabah** dan lihat kolom **Total saldo**. | Budi **Rp 325.000** (3 rekening: 275.000 + 50.000 + 0), Citra Rp 0 (1 rekening, ditutup), Dedi **Rp 50.000** (1 rekening), Eko dan OSIS Rp 0 "Belum ada rekening". | | |
| EKS-01 | **Ekspor data rekening (teller):** masih sebagai `teller`, buka **Tabungan → Rekening**. Lalu ketik di alamat browser `/rekening/ekspor`. | Tombol **Ekspor Excel** tidak tampil. Alamat menampilkan halaman **403**. | | |
| EKS-02 | Login `bendahara`, buka **Tabungan → Rekening** tanpa pencarian/filter, klik **Ekspor Excel** (di sebelah filter status). | File `rekening_YYYY-MM-DD_HHmm.xlsx` terunduh; tanggal dan jam sesuai waktu ekspor (WIB). Halaman daftar tidak berubah. | | |
| EKS-03 | Buka file tersebut di Excel/LibreOffice. | Kop: nama bank dari Pengaturan, "Data Rekening", "Diekspor <tanggal jam> WIB oleh Bendahara", "Filter: tidak ada (semua rekening, termasuk yang ditutup)". Kolom: No, Nomor rekening, Jenis rekening, Nama nasabah, No. nasabah, Jenis nasabah, NIS/NISN, Kelas, Status, Tanggal buka, Tanggal tutup, Saldo; **tidak ada** NIK, alamat, No. HP, atau data lahir. 5 baris urut nomor rekening: `198001012005011001` (Dedi, Guru, kolom NIS/NISN berisi NIP, Rp 50.000), `29999999901` (Budi, Tabungan Pendidikan, Rp 50.000), `9999999901` (Budi, NIS/NISN "24001 / 9999999901", X TKJ 1, Rp 275.000), `99999999011` (Budi, Ditutup, tanggal tutup T, Rp 0), `9999999902` (Citra, Ditutup, Rp 0). Baris **Total**: "5 rekening" dan **Rp 375.000**. | | |
| EKS-04 | Di file: klik sel Saldo dan Tanggal buka, lalu tulis `=SUM(...)` untuk kolom Saldo di sel kosong. | Saldo berupa angka berformat Rp (bisa dijumlah), tanggal berupa tanggal Excel (bisa diurutkan/difilter). Hasil SUM = baris Total. Nomor rekening tetap utuh (tidak berubah menjadi 1,98E+17). | | |
| EKS-05 | Di daftar, pilih filter status **Ditutup** → **Ekspor Excel**. Hapus filter, cari `Budi` dan pilih jenis **Tabungan Pendidikan** → **Ekspor Excel**. | Ekspor pertama: 2 baris (`99999999011`, `9999999902`), total Rp 0, kop "Filter: status ditutup". Ekspor kedua: 1 baris (`29999999901`), kop "Filter: pencarian "Budi"; jenis Tabungan Pendidikan". Isi selalu sama dengan daftar di layar (semua halaman). | | |
| EKS-06 | Buka **Sistem → Log aktivitas**, kategori **rekening**. | Ada catatan "Ekspor data rekening ke Excel (5 rekening)", "(2 rekening)", dan "(1 rekening)" oleh Bendahara, berisi filter jenis/status, "pencarian: ya/tidak", dan jumlah rekening. Kata `Budi` **tidak** tercatat. | | |

---

## 12. Cetak buku tabungan

Login sebagai `teller`. Kolom yang dicetak: No, Tanggal, Sandi, Debit, Kredit, Saldo, Paraf. Sandi: **01** setoran, **02** penarikan, **03** koreksi, **04** biaya administrasi, **05** tutup rekening, **06** autodebet keluar, **07** autodebet masuk. Paraf berisi inisial petugas yang mencatat transaksi (Teller → **TE**, Bendahara → **BE**). Skenario ini tidak menambah transaksi, jadi angka bagian lain tidak berubah.

| ID | Skenario & langkah | Hasil yang diharapkan | Hasil | Catatan |
| --- | --- | --- | --- | --- |
| CBT-01 | Buka buku tabungan R1. | Ada tombol **Cetak buku** dengan angka **5** (baris belum dicetak). | | |
| CBT-02 | Klik **Cetak buku**. | Pilihan **Belum dicetak** aktif, 5 baris tercentang: 1 (01, kredit 100.000, saldo 100.000, TE), 2 (01, kredit 250.000, saldo 350.000, TE), 3 (02, debit 75.000, saldo 275.000, TE), 4 (01, kredit 10.000, saldo 285.000, TE), 5 (03, debit 10.000, saldo 275.000, BE). Tanggal dd/mm/yy = T. "Buku ini belum pernah dicetak. 20 baris per halaman." Mulai halaman 1 baris 1; pratinjau menampilkan 5 baris di atas. | | |
| CBT-03 | Klik **Cetak**. Di dialog cetak browser, lihat pratinjaunya lalu tutup/batalkan. Pada pertanyaan "Apakah 5 baris buku tabungan tercetak dengan benar?" klik **Belum, jangan tandai**. | Pratinjau cetak hanya berisi 5 baris angka (tanpa menu, judul, garis, atau tombol). Setelah memilih Belum, semua baris tetap berstatus **Belum**. | | |
| CBT-04 | Klik **Cetak** lagi, cetak (atau simpan PDF), lalu klik **Ya, tandai sudah dicetak**. | "5 baris ditandai sudah dicetak. Cetak berikutnya mulai halaman 1 baris 6." Tabel: "Semua mutasi sudah dicetak." Info: "Terakhir terisi: halaman 1 baris 5." Di buku tabungan R1, angka pada tombol Cetak buku hilang. | | |
| CBT-05 | **Rentang nomor:** pilih Rentang nomor, Dari No `2` Sampai No `3`, klik **Tampilkan**. Ubah Mulai halaman 1 baris `2`. Cetak → Ya. | Tampil baris 2 dan 3 berstatus **Sudah dicetak**. Pratinjau menaruhnya di baris 2–3. Setelah ditandai, statusnya "Sudah dicetak 2×". | | |
| CBT-06 | **Halaman berganti:** Rentang nomor 1–5, Mulai halaman 1 baris `18`. Jangan cetak. | Info "Mencetak 5 baris di 2 halaman (halaman 1, 2)…": baris 1–3 di halaman 1 (baris 18–20), baris 4–5 di halaman 2. | | |
| CBT-07 | **Rentang tanggal:** buka Cetak buku R5 (Dedi), pilih Rentang tanggal T s.d. T, klik **Tampilkan**. | 3 baris: 1 (01, 200.000), 2 (01, 100.000), 3 (02, debit 250.000, saldo 50.000). | | |
| CBT-08 | **Centang manual:** di R5 pilihan Belum dicetak, hilangkan centang baris 2. Cetak → Ya. Lalu buka lagi pilihan Belum dicetak. | Pratinjau hanya baris 1 dan 3, berurutan di baris 1 dan 2 halaman buku. Setelah ditandai, yang tersisa belum dicetak hanya baris 2, dan posisi berikutnya halaman 1 baris 3. | | |
| CBT-09 | **Rekening ditutup:** buka buku tabungan R3 (ditutup) → Cetak buku. | Tetap bisa dicetak. Baris biaya administrasi bersandi **04** (debit 5.000) dan penutupan **05** (debit 15.000, saldo 0). | | |
| CBT-10 | Login `bendahara`, buka Cetak buku R1. | Halaman bisa dibuka dan dicetak oleh bendahara. | | |
| CBT-11 | **Atur posisi:** sebagai bendahara buka Pengaturan → kartu **Umum**, ubah "Baris per halaman buku tabungan" menjadi `25` dan "Jarak atas cetak buku (mm)" menjadi `30`. Simpan, buka Cetak buku R1. Kembalikan ke `20` dan `20`. | Info menjadi "25 baris per halaman" dan pratinjau bergeser ke bawah. Setelah dikembalikan, kembali 20 baris. | | |
| CBT-12 | Login `admin1`, ketik alamat `/rekening/<id R1>/cetak`. | Halaman **403**. | | |

---

## 13. Penerimaan kas

Login sebagai `teller`. Menu **Kas → Penerimaan kas**.

Saldo kas tersedia saat masuk bagian ini harus **Rp 383.000**.

| ID | Skenario & langkah | Hasil yang diharapkan | Hasil | Catatan |
| --- | --- | --- | --- | --- |
| KAS-01 | Buka Penerimaan kas. | Tampil tanggal T dan **Saldo kas tersedia Rp 383.000**. Ada kolom Kategori, Nasabah (opsional), Nominal, Keterangan, dan tabel riwayat (kosong). | | |
| KAS-02 | Buka pilihan Kategori. | Hanya akun pendapatan: Pendapatan administrasi, Pendapatan jasa pinjaman, Pendapatan penjualan buku tabungan. | | |
| KAS-03 | Pilih **Pendapatan penjualan buku tabungan**. | Nominal otomatis Rp 15.000 dan keterangan otomatis "Penjualan buku tabungan". | | |
| KAS-04 | Pilih nasabah `Budi Santoso`, klik **Simpan penerimaan**, konfirmasi. | "Penerimaan kas KM-<tahun>-000001 sebesar Rp 15.000 tercatat." Muncul di tabel; saldo kas tersedia Rp 398.000. | | |
| KAS-05 | Buka buku tabungan R1 Budi. | Saldo **tetap Rp 275.000**; penjualan buku tidak muncul di mutasi rekening. | | |
| KAS-06 | **Keterangan wajib:** pilih kategori Pendapatan administrasi, nominal `10.000`, keterangan kosong. | Tombol simpan tidak aktif, atau muncul pesan keterangan wajib diisi. | | |
| KAS-07 | Isi keterangan `Biaya cetak ulang kartu`, tanpa nasabah. Simpan dan konfirmasi. | "Penerimaan kas KM-<tahun>-000002 sebesar Rp 10.000 tercatat." Saldo kas tersedia Rp 408.000. | | |
| KAS-08 | Klik baris KM-…-000001 di tabel. | Halaman **Bukti Penerimaan kas** dengan kop (nama bank, sekolah, alamat), nomor, Tanggal, Diterima dari: Budi Santoso, Untuk pembayaran: Penjualan buku tabungan, Kategori, Jumlah Rp 15.000, terbilang, dan kolom tanda tangan. | | |
| KAS-09 | Klik **Cetak bukti**. | Pratinjau cetak hanya berisi bukti (tanpa menu dan tombol), muat di satu halaman. | | |
| KAS-10 | Sebagai teller, periksa halaman bukti. | Tombol **Batalkan** tidak tampil; **Lihat jurnal** juga tidak tampil. | | |
| KAS-11 | Di tabel riwayat, cari `cetak`, lalu filter kategori Pendapatan penjualan buku tabungan. | Pencarian: KM-…-000002. Filter: KM-…-000001. | | |

---

## 14. Pengeluaran kas

Login sebagai `teller`. Menu **Kas → Pengeluaran kas**.

| ID | Skenario & langkah | Hasil yang diharapkan | Hasil | Catatan |
| --- | --- | --- | --- | --- |
| KEL-01 | Buka Pengeluaran kas. | Saldo kas tersedia **Rp 408.000**. Tidak ada kolom nasabah. Kategori berisi akun beban: Beban bunga tabungan, Beban operasional, Beban perlengkapan & ATK. | | |
| KEL-02 | Kategori Beban perlengkapan & ATK, nominal `45.000`, keterangan `Beli kertas & tinta`. **Simpan pengeluaran**, konfirmasi. | "Pengeluaran kas KK-<tahun>-000001 sebesar Rp 45.000 tercatat." Saldo kas tersedia Rp 363.000. | | |
| KEL-03 | Kategori Beban operasional, nominal `20.000`, keterangan `Fotokopi formulir`. Simpan. | "Pengeluaran kas KK-<tahun>-000002 sebesar Rp 20.000 tercatat." Saldo kas tersedia Rp 343.000. | | |
| KEL-04 | **Melebihi saldo kas:** Beban operasional, nominal `99.999.999`, keterangan `Uji`. | "Saldo kas tidak cukup: tersedia Rp 343.000, dibutuhkan Rp 99.999.999." Tidak tercatat. | | |
| KEL-05 | Buka bukti KK-…-000001. | Judul **Bukti Pengeluaran kas**, baris "Dibayarkan untuk: Beli kertas & tinta", tanpa "Diterima dari". Tanda tangan Penerima dan Petugas. | | |

---

## 15. Pembatalan bukti kas

Login sebagai `bendahara`.

| ID | Skenario & langkah | Hasil yang diharapkan | Hasil | Catatan |
| --- | --- | --- | --- | --- |
| BTL-01 | Buka bukti KM-…-000002 (Rp 10.000). | Ada tombol **Lihat jurnal**, **Batalkan**, dan **Cetak bukti**. | | |
| BTL-02 | Klik **Batalkan**, kosongkan alasan, lalu klik **Batalkan bukti**. | Ditolak: alasan wajib diisi. | | |
| BTL-03 | Isi alasan `Salah catat`, klik **Batalkan bukti**. | "KM-<tahun>-000002 dibatalkan." Bukti bertanda **DIBATALKAN** dengan keterangan "Dibatalkan oleh Bendahara pada … Alasan: Salah catat". Tombol Batalkan hilang. | | |
| BTL-04 | Batalkan KK-…-000002 (Rp 20.000) dengan alasan `Dibayar dari dana OSIS`. | "KK-<tahun>-000002 dibatalkan." | | |
| BTL-05 | Buka Penerimaan kas. | KM-…-000002 tercoret dengan tanda **Dibatalkan**. Total tidak menghitungnya (Total = Rp 15.000). Saldo kas tersedia **Rp 353.000**. | | |
| BTL-06 | Buka Pengeluaran kas. | KK-…-000002 tercoret, Total = Rp 45.000. | | |
| BTL-07 | **Batal dua kali:** buka lagi bukti KM-…-000002 dan KK-…-000002. | Tidak ada tombol Batalkan pada bukti yang sudah dibatalkan. | | |

---

## 16. Bagan akun

Login sebagai `bendahara`. Menu **Keuangan → Bagan akun**.

| ID | Skenario & langkah | Hasil yang diharapkan | Hasil | Catatan |
| --- | --- | --- | --- | --- |
| AKN-01 | Buka Bagan akun. | 12 akun dikelompokkan per kategori: Aset (1-101 Kas, 1-102 Bank, 1-201 Piutang pinjaman), Kewajiban (2-101), Ekuitas (3-101, 3-201), Pendapatan (4-101, 4-102 Pendapatan jasa pinjaman, 4-103), Beban (5-101, 5-102, 5-103). Akun sistem bertanda **Sistem** (termasuk 1-201 dan 4-102 yang dipakai jurnal pinjaman). Kolom Dipakai pada Kas lebih dari 0. | | |
| AKN-02 | Periksa tombol pada 1-101 Kas. | Tidak ada tombol Nonaktifkan dan Hapus. | | |
| AKN-03 | Ubah 1-101 Kas: coba ganti kategori. | Pilihan kategori terkunci dengan penjelasan. Nama boleh diubah (jangan disimpan). | | |
| AKN-04 | **Tambah akun** kode `5-104`, nama `Beban konsumsi rapat`, kategori Beban. Simpan. | "Akun 5-104 Beban konsumsi rapat ditambahkan." | | |
| AKN-05 | Validasi: tambah akun dengan kode `ABC`, lalu kode `5-104`, lalu nama `Kas`. | Kode `ABC`: "Kode akun diawali angka dan hanya berisi angka, titik, atau tanda "-", mis. 5-103." Kode/nama duplikat: sudah digunakan. | | |
| AKN-06 | Buka Pengeluaran kas (sebagai bendahara). | 5-104 Beban konsumsi rapat muncul di pilihan Kategori. | | |
| AKN-07 | Kembali ke Bagan akun, **Nonaktifkan** 5-104. Buka lagi Pengeluaran kas. | "Akun 5-104 Beban konsumsi rapat dinonaktifkan." Akun tidak muncul lagi di Kategori. | | |
| AKN-08 | **Hapus** akun 5-104 (belum dipakai). | "Akun berhasil dihapus." | | |
| AKN-09 | Periksa 5-103 Beban perlengkapan & ATK (sudah dipakai di KK-…-000001). | Tidak ada tombol Hapus; kategori tidak bisa diubah. | | |

---

## 17. Jurnal umum

Login sebagai `bendahara`. Menu **Keuangan → Jurnal umum**.

| ID | Skenario & langkah | Hasil yang diharapkan | Hasil | Catatan |
| --- | --- | --- | --- | --- |
| JRN-01 | Buka Jurnal umum. | Daftar jurnal otomatis dari setoran, penarikan, biaya, penutupan, koreksi, penerimaan dan pengeluaran kas (termasuk pembatalannya), lengkap dengan nomor JU-<tahun>-…. | | |
| JRN-02 | Filter sumber **Transaksi tabungan & kas**, lalu **Jurnal umum**. | Filter pertama: semua jurnal otomatis. Filter kedua: kosong (belum ada jurnal manual). | | |
| JRN-03 | **Cocokkan pola jurnal otomatis.** Buka jurnal untuk masing-masing transaksi berikut dan periksa akun di sisi Debit dan Kredit:<br>a. Setoran Budi Rp 250.000<br>b. Penarikan Budi Rp 75.000<br>c. Biaya administrasi penutupan R3 Rp 5.000<br>d. Penutupan R3 Rp 15.000<br>e. Pembalik setoran Rp 10.000<br>f. KM-…-000001 Rp 15.000<br>g. KK-…-000001 Rp 45.000<br>h. Pembatalan KM-…-000002 | a. D Kas / K Simpanan tabungan nasabah<br>b. D Simpanan / K Kas<br>c. D Simpanan / K Pendapatan administrasi<br>d. D Simpanan / K Kas<br>e. D Simpanan / K Kas (kebalikan setoran)<br>f. D Kas / K Pendapatan penjualan buku tabungan<br>g. D Beban perlengkapan & ATK / K Kas<br>h. D Pendapatan administrasi / K Kas, keterangan "Pembatalan KM-…-000002: Salah catat" | | |
| JRN-04 | Buka jurnal otomatis setoran Budi. | Sumber tertaut ke rekening R1. **Tidak ada** tombol Koreksi. | | |
| JRN-05 | Buka jurnal KM-…-000001. | Sumber tertaut ke bukti kas KM-…-000001. Tidak ada tombol Koreksi. | | |
| JRN-06 | Klik **Catat jurnal**. Tanggal terisi T. Isi keterangan `Setoran modal awal`, baris 1: Kas debit `500.000`; baris 2: Modal kredit `400.000`. | Tampil "Selisih Rp 100.000"; tombol **Simpan jurnal** tidak aktif. | | |
| JRN-07 | Ubah kredit Modal menjadi `500.000`. | Tampil **Seimbang**; tombol aktif. | | |
| JRN-08 | Isi debit pada baris Modal. | Kolom kredit di baris yang sama otomatis kosong (satu baris hanya debit atau kredit). Kembalikan: Modal kredit `500.000`. | | |
| JRN-09 | Klik **Tambah baris**, biarkan baris ke-3 tanpa akun dan nominal, lalu simpan. | Ditolak pada baris ke-3 (akun wajib dipilih / isi debit atau kredit). Klik **Hapus baris** pada baris ke-3. | | |
| JRN-10 | Coba hapus baris sampai tersisa 2. | Tombol Hapus baris tidak aktif saat tinggal 2 baris. | | |
| JRN-11 | Simpan jurnal setoran modal. | "Jurnal JU-<tahun>-… tersimpan." Halaman detail menampilkan D Kas Rp 500.000 / K Modal Rp 500.000, sumber Jurnal umum, dicatat oleh Bendahara. | | |
| JRN-12 | **Jurnal salah lalu dikoreksi:** catat jurnal `Pindah kas ke bank`, D Bank `100.000` / K Kas `100.000`. Simpan. Lalu klik **Koreksi**, alasan `Belum disetor ke bank`, klik **Buat jurnal pembalik**. | "Jurnal JU-… dikoreksi dengan JU-…." Jurnal baru: D Kas 100.000 / K Bank 100.000, keterangan "Koreksi JU-…: Belum disetor ke bank". Di daftar jurnal, jurnal asal bertanda **Dikoreksi**. | | |
| JRN-13 | Buka jurnal asal dan jurnal pembalik dari JRN-12. | Keduanya **tidak** punya tombol Koreksi lagi. | | |
| JRN-14 | Cari `modal` di daftar jurnal. | Muncul jurnal Setoran modal awal. | | |

---

## 18. Laporan keuangan

Login sebagai `teller`. Menu **Laporan → Laporan keuangan**. Periode bawaan: tanggal 1 bulan ini s.d. T.

**Angka yang diharapkan setelah bagian 1–17**

| Pos | Nilai |
| --- | --- |
| Kas (1-101) | Rp 853.000 |
| Bank (1-102) | Rp 0 |
| Simpanan tabungan nasabah (2-101) | Rp 375.000 |
| Modal (3-101) | Rp 500.000 |
| Pendapatan administrasi (4-101) | Rp 8.000 |
| Pendapatan penjualan buku tabungan (4-103) | Rp 15.000 |
| Beban perlengkapan & ATK (5-103) | Rp 45.000 |
| Beban operasional (5-102) | Rp 0 |
| **Rugi bersih** | **Rp 22.000** |

| ID | Skenario & langkah | Hasil yang diharapkan | Hasil | Catatan |
| --- | --- | --- | --- | --- |
| LAP-01 | Buka halaman Laporan keuangan. | Kartu: Saldo kas **Rp 853.000**, Total aset **Rp 853.000** (tanpa tanda "Neraca tidak seimbang"), Kewajiban **Rp 375.000**, Laba (rugi) periode **-Rp 22.000** (rugi). Ada tautan ke 5 laporan. | | |
| LAP-02 | **Neraca.** | Aset: Kas 853.000 (Bank 0), Total aset 853.000. Kewajiban: Simpanan tabungan nasabah 375.000. Ekuitas: Modal 500.000, Laba berjalan -22.000, Total ekuitas 478.000. Total kewajiban & ekuitas **853.000 = Total aset**. Hanya ada filter "Per tanggal". | | |
| LAP-03 | **Laba rugi.** | Pendapatan administrasi 8.000, Pendapatan penjualan buku tabungan 15.000, Total pendapatan 23.000. Beban perlengkapan & ATK 45.000, Total beban 45.000. **Rugi bersih 22.000**. | | |
| LAP-04 | **Arus kas.** | Saldo kas awal periode 0. Total penerimaan **1.345.000**, Total pengeluaran **492.000**, Kenaikan kas 853.000, Saldo kas akhir periode **853.000**. Pemindahan kas ke bank dan koreksinya (JRN-12) tidak ikut dihitung. | | |
| LAP-05 | **Neraca saldo.** | Debit: Kas 853.000, Beban perlengkapan & ATK 45.000 → total **898.000**. Kredit: Simpanan 375.000, Modal 500.000, Pendapatan administrasi 8.000, Pendapatan penjualan buku tabungan 15.000 → total **898.000**. Seimbang. | | |
| LAP-06 | **Buku besar**, akun Kas (bawaan). | Daftar semua jurnal yang menyentuh Kas berurutan, dengan saldo berjalan. Saldo akhir **853.000**. | | |
| LAP-07 | Buku besar, ganti akun ke **Simpanan tabungan nasabah**. | Saldo akhir **375.000**. | | |
| LAP-08 | Buku besar, akun **Bank**. | Debit 100.000 dan kredit 100.000 (JRN-12), saldo akhir 0. | | |
| LAP-09 | **Periode kosong:** Laba rugi dengan periode bulan lalu (tanggal 1 s.d. akhir bulan lalu). | Semua angka 0. | | |
| LAP-10 | **Tanggal terbalik:** isi Dari = T, Sampai = tanggal 1 bulan ini (lebih awal). | Laporan tetap tampil; periode otomatis ditukar dan angka sama dengan LAP-03. | | |
| LAP-11 | **Excel:** di Neraca klik **Excel**. Ulangi di Laba rugi. | Terunduh `neraca_<T>.xlsx` dan `laba_rugi_<tgl1>_<T>.xlsx`. Dibuka di Excel: ada kop (nama bank, sekolah), judul, periode, angka sama dengan layar, angka negatif berwarna merah. | | |
| LAP-12 | **Cetak:** di Neraca klik **Cetak** (coba juga saat mode gelap). | Pratinjau cetak berlatar putih, berisi kop, judul, "Per <tanggal>", tabel, dan tanda tangan "Mengetahui, Kepala Sekolah" (nama kepala sekolah dari Pengaturan) serta "Bendahara", dengan "Semarang, <tanggal>". | | |

---

## 19. Dashboard

Login sebagai `teller`. Menu **Dashboard**.

| ID | Skenario & langkah | Hasil yang diharapkan | Hasil | Catatan |
| --- | --- | --- | --- | --- |
| DSB-01 | Buka Dashboard. | Subjudul "Ringkasan tanggal transaksi <T>". | | |
| DSB-02 | Periksa kartu **Saldo kas hari ini**. | **Rp 1.353.000**, dengan catatan Modal sesi Rp 1.000.000 + mutasi kas Rp 353.000 (termasuk kas lain-lain -Rp 30.000). Jurnal setoran modal (JRN-11) **tidak** dihitung di sini. | | |
| DSB-03 | Kartu **Setoran hari ini**. | **Rp 800.000**, 9 transaksi. | | |
| DSB-04 | Kartu **Penarikan hari ini**. | **Rp 407.000**, 5 transaksi (termasuk penutupan R3 Rp 15.000). | | |
| DSB-05 | Kartu **Total saldo tabungan**. | **Rp 375.000**, 3 rekening aktif. | | |
| DSB-06 | Kartu **Nasabah aktif**. | **5** (Budi, Citra, Dedi, Eko, OSIS), atau **6** bila NSB-12 dikerjakan. | | |
| DSB-07 | Klik kartu Saldo kas hari ini, Total saldo tabungan, lalu Nasabah aktif. | Membuka halaman Sesi kas, daftar Rekening, dan daftar Nasabah. | | |
| DSB-08 | **Ganti tanggal:** Pengaturan → Tanggal transaksi aktif = besok (T+1). Simpan, lalu buka Dashboard. | Tanggal di bagian atas berubah dan tanda menjadi **Sesi kas belum dibuka**. Setoran dan Penarikan hari ini Rp 0; Saldo kas hari ini Rp 0 dengan catatan "Sesi kas belum dibuka"; Total saldo tabungan tetap Rp 375.000. | | |
| DSB-08a | Masih T+1, buka **Kas → Sesi kas**. | Yang tampil adalah sesi tanggal **T** (masih terbuka) dengan peringatan bahwa sesi ini belum ditutup sedangkan tanggal transaksi sudah berganti. Form buka sesi baru **tidak** tampil. Jangan tutup sesi dulu. | | |
| DSB-09 | Masih T+1, sebagai teller setor R2 `5.000`. Lalu login `bendahara` dan setor R2 `5.000`. | Keduanya ditolak: "Sesi kas tanggal <T+1> belum dibuka. Buka sesi kas terlebih dahulu." Saldo R2 tetap Rp 50.000; Dashboard: Setoran hari ini Rp 0. | | |
| DSB-10 | Kembalikan Tanggal transaksi aktif ke **T**. | Tanda kembali **Sesi kas terbuka**. Dashboard kembali ke angka DSB-02 s.d. DSB-05. | | |

---

## 20. Tutup sesi kas & laporan kas harian

Login sebagai `teller`. Pastikan Tanggal transaksi aktif sudah dikembalikan ke **T** (DSB-10).

**Rekap uang fisik tanggal T yang diharapkan**

| Pos | Jumlah transaksi | Nilai |
| --- | --- | --- |
| Modal awal | | Rp 1.000.000 |
| Pemasukan: Setoran tabungan (termasuk setoran awal) | 9 | Rp 800.000 |
| Pemasukan: 4-103 Pendapatan penjualan buku tabungan | 1 | Rp 15.000 |
| Pemasukan: 4-101 Pendapatan administrasi | 1 | Rp 10.000 |
| Pemasukan: Koreksi & pembatalan (batal KK-…-000002) | 1 | Rp 20.000 |
| **Total pemasukan** | | **Rp 845.000** |
| Pengeluaran: Penarikan tabungan | 4 | Rp 392.000 |
| Pengeluaran: Penutupan rekening | 1 | Rp 15.000 |
| Pengeluaran: 5-103 Beban perlengkapan & ATK | 1 | Rp 45.000 |
| Pengeluaran: 5-102 Beban operasional | 1 | Rp 20.000 |
| Pengeluaran: Koreksi & pembatalan (koreksi setoran R1, batal KM-…-000002) | 2 | Rp 20.000 |
| **Total pengeluaran** | | **Rp 492.000** |
| **Saldo kas akhir** | | **Rp 1.353.000** (sama dengan DSB-02) |

Biaya administrasi penutupan (Rp 5.000 dan Rp 3.000) tidak dihitung karena tidak ada uang fisik yang berpindah.

| ID | Skenario & langkah | Hasil yang diharapkan | Hasil | Catatan |
| --- | --- | --- | --- | --- |
| TSK-01 | Buka Kas → Sesi kas. | Sesi tanggal T, **Terbuka**. Pemasukan Rp 845.000, Pengeluaran Rp 492.000, **Saldo kas seharusnya Rp 1.353.000**. | | |
| TSK-02 | Klik **Laporan kas harian** (atau menu Laporan → Laporan kas harian). | Tanggal T, tanda **Sesi terbuka**. Isi sama dengan tabel rekap di atas. Rincian transaksi berisi semua transaksi tanggal T beserta jam, jenis, nomor rekening/bukti, nasabah, masuk/keluar, dan petugas. Tidak ada baris biaya administrasi. | | |
| TSK-03 | Kembali ke Sesi kas. Isi Uang fisik di laci `1.353.000`. | Tanda **Cocok**. | | |
| TSK-04 | Ubah uang fisik menjadi `1.350.000`. | Tanda **Kurang**, "Selisih -Rp 3.000". Tombol **Tutup sesi** tidak aktif selama keterangan kosong. | | |
| TSK-05 | Isi keterangan `Uang kembalian kurang`, klik **Tutup sesi**, konfirmasi. | Konfirmasi menyebut saldo seharusnya Rp 1.353.000 dan uang fisik Rp 1.350.000. Lalu: "Sesi kas <T> ditutup. Uang fisik kurang Rp 3.000." Tanda **Ditutup**; ringkasan menampilkan uang fisik, selisih -Rp 3.000, dan keterangan. Bagian atas: **Sesi kas ditutup**. | | |
| TSK-06 | **Transaksi setelah tutup:** coba setor R1 `1.000`, lalu catat penerimaan kas apa saja. | Keduanya ditolak: "Sesi kas tanggal <T> sudah ditutup." | | |
| TSK-07 | Buka Laporan kas harian tanggal T. | Tanda **Sesi ditutup**. Tampil "Uang fisik saat sesi ditutup Rp 1.350.000", "Selisih -Rp 3.000" (merah), dan keterangan. Baris "Teller piket: Budi Santoso (X TKJ 1), Citra Lestari (XI AK 2) — hadir pukul HH.MM" (jam sama dengan SES-03). Dibuka/ditutup oleh Teller beserta jamnya. | | |
| TSK-08 | Klik **Cetak**, lalu **Excel**. | Cetak: kop, judul "Laporan kas harian", tanggal, tabel, rincian, dan tanda tangan Bendahara & Teller piket (nama Budi Santoso, Citra Lestari). Excel: terunduh `kas_harian_<T>.xlsx` dengan baris Teller piket dan angka yang sama. | | |
| TSK-09 | Di Laporan kas harian, pilih tanggal **T+1**. | Peringatan "Sesi kas tanggal ini belum dibuka, sehingga modal awal dihitung Rp 0." Pemasukan dan pengeluaran "Tidak ada", saldo kas akhir Rp 0 (transaksi DSB-09 ditolak). | | |
| TSK-10 | **Sesi hari berikutnya:** Pengaturan → Tanggal transaksi aktif = T+1. Buka Sesi kas. | Form buka sesi tampil dengan Modal awal otomatis **Rp 1.350.000** (uang fisik saat sesi T ditutup). Pilih teller piket **Budi Santoso** saja, klik **Buka sesi** → sesi T+1 terbuka dengan jam hadir baru. Riwayat sesi berisi dua baris dengan teller piket masing-masing. | | |

---

## 21. Autodebet

Autodebet memindahbukukan saldo **Tabungan Pelajar** nasabah ke rekening tabungan lain miliknya (Wisata, Wisuda, Foto Katalog, Pendidikan, dst.) secara mingguan atau bulanan. Autodebet diproses otomatis **saat sesi kas dibuka**, untuk semua jadwal yang jatuh tempo sampai tanggal transaksi (termasuk yang terlewat). Tidak ada uang fisik, jadi kas teller tidak berubah. Di buku tabungan sandinya **06** (autodebet keluar) dan **07** (autodebet masuk).

Login sebagai `teller`. Saat mulai: tanggal transaksi **T+1** dengan sesi kas terbuka (TSK-10), R1 Budi (Tabungan Pelajar) Rp 275.000, R2 Budi (Tabungan Pendidikan) Rp 50.000. Notasi **H** = nama hari dari tanggal T+2 (mis. Rabu).

**Cara pindah tanggal** (dipakai beberapa kali di bawah): Kas → Sesi kas → isi uang fisik sama dengan saldo seharusnya → **Tutup sesi**; Pengaturan → Tanggal transaksi aktif = tanggal baru; Kas → Sesi kas → pilih teller piket Budi Santoso → **Buka sesi** (modal terisi otomatis).

| ID | Skenario & langkah | Hasil yang diharapkan | Hasil | Catatan |
| --- | --- | --- | --- | --- |
| ADB-01 | Buka **Tabungan → Autodebet**. | Daftar kosong: "Belum ada autodebet." Ada tombol **Tambah autodebet**. | | |
| ADB-02 | Buka buku tabungan R1, lalu R2. | R1 (Tabungan Pelajar) **tidak** punya kotak autodebet. R2 menampilkan "Rekening ini belum punya autodebet dari Tabungan Pelajar." dengan tombol **Buat autodebet**. | | |
| ADB-03 | Di Autodebet klik **Tambah autodebet**, ketik `Budi` di Rekening tujuan. | Hanya R2 (29999999901, Tabungan Pendidikan) yang muncul; R1 (Tabungan Pelajar) dan R3 (ditutup) tidak. Tutup dialog. | | |
| ADB-04 | Dari buku tabungan R2 klik **Buat autodebet**. Isi nominal `20.000`, target saldo `50.000`, lalu simpan. | Form terbuka dengan rekening tujuan R2 sudah terisi, petunjuk "Saldo saat ini Rp 50.000". Ditolak: "Target harus lebih besar dari saldo rekening saat ini (Rp 50.000)." | | |
| ADB-05 | Ubah: Mingguan, Setiap hari **H**, Mulai **T+2**, Target saldo `100.000`, Keterangan `Study tour`. Klik **Buat autodebet**. | "Autodebet Rp 20.000 tiap H dibuat. Jatuh tempo pertama <T+2>." Halaman detail: Tiap H (mingguan), target Rp 50.000 / Rp 100.000 (50%) (saldo R2 terhadap target), dari R1 ke R2, riwayat "Belum pernah diproses." | | |
| ADB-06 | Coba buat autodebet lagi untuk R2. | "Rekening 29999999901 sudah punya autodebet." | | |
| ADB-07 | **Pindah tanggal ke T+2** (lihat cara di atas). | Pesan buka sesi diakhiri "Autodebet: 1 berhasil (Rp 20.000)." | | |
| ADB-08 | Buka R1, R2, dan detail autodebet. | R1 Rp 255.000 dengan baris **Autodebet keluar** Rp 20.000 "Autodebet ke 29999999901". R2 Rp 70.000 dengan baris **Autodebet masuk**. Detail: Rp 70.000 / Rp 100.000 (70%), "dari autodebet Rp 20.000", riwayat 1 baris **Berhasil**, jatuh tempo berikutnya T+9. | | |
| ADB-09 | **Bukan uang fisik:** buka Kas → Sesi kas dan Laporan kas harian tanggal T+2. Lalu login `bendahara`, buka buku tabungan R2 dan klik **Koreksi** pada baris Autodebet masuk. | Pemasukan/pengeluaran sesi kas tetap Rp 0 dan autodebet tidak muncul di rincian laporan kas harian. Koreksi ditolak: "Transaksi autodebet tidak bisa dikoreksi per baris." | | |
| ADB-10 | **Jadwal terlewat & target:** pindah tanggal ke **T+16** (melewati T+9). | Pesan "Autodebet: 2 berhasil (Rp 30.000), 1 mencapai target." Detail: status **Target tercapai**, Rp 100.000 / Rp 100.000 (100%) dengan "dari autodebet Rp 50.000", riwayat jadwal T+2, T+9, T+16 dengan nominal 20.000, 20.000, 10.000 (debet terakhir sebesar sisa). R1 Rp 225.000, R2 Rp 100.000. Tombol Ubah/Hentikan tidak tampil. | | |
| ADB-11 | **Saldo kurang:** buat autodebet baru untuk R2: nominal `1.000.000`, Mingguan, hari **H**, Mulai **T+23**, tanpa target. Lalu pindah tanggal ke **T+23**. | Autodebet baru bisa dibuat (yang lama sudah selesai). Pesan buka sesi "Autodebet: 0 berhasil (Rp 0), 1 gagal." Riwayat: **Gagal** "Saldo tidak cukup. Saldo Rp 225.000, penarikan Rp 1.000.000." Saldo R1 dan R2 tidak berubah; jatuh tempo maju ke T+30. | | |
| ADB-12 | Klik **Hentikan** → konfirmasi. Pindah tanggal ke **T+30**. Lalu klik **Lanjutkan**. | Status **Dihentikan**; buka sesi T+30 tidak memproses autodebet (tidak ada riwayat T+30). Setelah dilanjutkan: "Autodebet dilanjutkan. Jatuh tempo berikutnya <T+37>." | | |
| ADB-13 | Klik **Ubah**: nominal `25.000`, Bulanan, Setiap tanggal `5`, target `200.000`. Simpan. | "Autodebet diperbarui." Jadwal menjadi "Tiap tanggal 5", jatuh tempo berikutnya tanggal 5 terdekat setelah T+30. | | |
| ADB-14 | Buka **Cetak buku** R1 dan R2 (pilihan Belum dicetak). | Baris autodebet bersandi **06** di R1 (debit) dan **07** di R2 (kredit). Jangan tandai sudah dicetak. | | |
| ADB-15 | Filter daftar Autodebet dengan status **Selesai**, lalu **Aktif**. | Selesai: autodebet R2 pertama. Aktif: autodebet R2 kedua (25.000 bulanan). | | |
| ADB-16 | Login `admin1`. | Menu Autodebet tidak tampil; alamat `/autodebet` → 403. | | |

---

## 22. Log aktivitas

Login sebagai `bendahara`. Menu **Sistem → Log aktivitas**.

| ID | Skenario & langkah | Hasil yang diharapkan | Hasil | Catatan |
| --- | --- | --- | --- | --- |
| LOG-01 | Buka Log aktivitas. | Daftar terbaru di atas, kolom Waktu, Pengguna, Kategori, Aktivitas. | | |
| LOG-02 | Filter kategori **auth**. | Ada catatan login, logout, dan ganti kata sandi (AUTH-15). | | |
| LOG-03 | Filter kategori **pengguna**. | Ada pembuatan `admin1` dan `teller2`, perubahan nama, reset kata sandi, perubahan peran, nonaktif/aktif. | | |
| LOG-04 | Klik/expand catatan perubahan nama `teller2`. | Tampil nilai lama "Teller Dua" dan nilai baru "Teller Kedua". | | |
| LOG-05 | Filter kategori **pengaturan**. | Ada perubahan tanggal transaksi, biaya, dll. dengan nilai lama dan baru. | | |
| LOG-05a | Filter kategori **sesi_kas**. | Ada pembukaan sesi (modal awal), "Teller piket hadir" dengan nama siswa dan jamnya, serta penutupan sesi (saldo sistem, uang fisik, selisih, keterangan). | | |
| LOG-06 | Filter pengguna **Teller** dan kategori **nasabah**. | Pembuatan dan perubahan nasabah oleh teller. | | |
| LOG-07 | Filter tanggal Dari = Sampai = kemarin. Lalu klik **Reset**. | Kosong (semua aktivitas hari ini). Reset menampilkan semua lagi. | | |

---

## 23. Hak akses per peran

Login bergantian sebagai `teller`, `admin1`, dan `bendahara`. Beri ✅ bila sesuai tabel.

### 23.1 Menu yang tampil

| Menu | teller | admin1 | bendahara |
| --- | --- | --- | --- |
| Dashboard | tampil | tampil | tampil |
| Data Master → Nasabah | tampil | **tidak** | tampil |
| Data Master → Daftar siswa | tampil | tampil | tampil |
| Data Master → Jenis Rekening | **tidak** | tampil | tampil |
| Tabungan → Setor / Tarik | tampil | **tidak** | tampil |
| Tabungan → Rekening | tampil | **tidak** | tampil |
| Tabungan → Autodebet | tampil | **tidak** | tampil |
| Kas → Sesi kas | tampil | **tidak** | tampil |
| Kas → Penerimaan kas / Pengeluaran kas | tampil | **tidak** | tampil |
| Keuangan → Pinjaman | tampil | **tidak** | tampil |
| Keuangan → Jurnal umum / Bagan akun | **tidak** | **tidak** | tampil |
| Laporan → Laporan kas harian | tampil | **tidak** | tampil |
| Laporan → Laporan keuangan | tampil | **tidak** | tampil |
| Sistem → Pengaturan | tampil | tampil | tampil |
| Sistem → Pengguna | **tidak** | tampil | tampil |
| Sistem → Perangkat | **tidak** | **tidak** | tampil |
| Sistem → Log aktivitas | **tidak** | **tidak** | tampil |

| ID | Skenario & langkah | Hasil yang diharapkan | Hasil | Catatan |
| --- | --- | --- | --- | --- |
| HAK-01 | Login `teller`, cocokkan menu dengan tabel 23.1. | Sesuai kolom teller. | | |
| HAK-02 | Login `admin1` (`Rahasia123`), cocokkan menu. | Sesuai kolom admin1. | | |
| HAK-03 | Login `bendahara`, cocokkan menu. Buka **Pinjaman**. | Sesuai kolom bendahara. Pinjaman menampilkan daftar pinjaman dan tombol **Pinjaman baru**. | | |
| HAK-04 | Sebagai `teller`, ketik langsung di alamat browser: `/jurnal`, `/akun`, `/pengguna`, `/log-aktivitas`, `/jenis-rekening`, `/perangkat`, `/rekening/ekspor`. | Setiap alamat menampilkan halaman **403 / tidak punya akses**, bukan isi halaman. | | |
| HAK-05 | Sebagai `admin1`, ketik `/rekening`, `/nasabah`, `/transaksi`, `/kas/penerimaan`, `/kas/sesi`, `/laporan`, `/laporan/harian`, `/autodebet`, `/perangkat`, `/pinjaman`. | Semua 403. Tanda sesi kas tidak tampil di bagian atas. | | |
| HAK-06 | Sebagai `teller`, buka Pengaturan. | Kartu **Operasional harian** bisa diubah. Kartu **Keuangan** dan **Umum** bertanda **Hanya lihat**, isian abu-abu, tanpa tombol Simpan. | | |
| HAK-07 | Sebagai `admin1`, buka Pengaturan. | Kartu **Umum** bisa diubah; **Operasional harian** dan **Keuangan** hanya lihat. | | |
| HAK-08 | Sebagai `admin1`, buka Jenis Rekening dan Pengguna. Tambah, ubah, reset kata sandi tersedia. | Bisa dipakai seperti bendahara. | | |
| HAK-09 | Sebagai `teller`, buka detail nasabah Budi dan bukti kas KM-…-000001. | Tidak ada tombol Nonaktifkan/Hapus nasabah; tidak ada tombol Batalkan dan Lihat jurnal pada bukti. | | |
| HAK-10 | Sebagai `admin1`, buka Dashboard. | Kartu angka tampil, tetapi kartu Total saldo tabungan dan Nasabah aktif tidak bisa diklik. | | |

---

## 24. Uji umum & ketahanan

> **Perhatian:** skenario UMM-05 dan UMM-06 menambah transaksi, sehingga angka di bagian 18, 19, dan 20 tidak berlaku lagi setelahnya. Keduanya dikerjakan pada tanggal terakhir bagian 21 (sesi kas dari ADB-12 masih terbuka); saat itu saldo R1 Rp 225.000 dan R2 Rp 100.000.

| ID | Skenario & langkah | Hasil yang diharapkan | Hasil | Catatan |
| --- | --- | --- | --- | --- |
| UMM-01 | Ketik alamat yang tidak ada, mis. `/tidak-ada`. Juga `/laporan/tidak-ada`. | Halaman **404** yang rapi dengan tombol **Kembali ke dashboard**. | | |
| UMM-02 | **Sesi kedaluwarsa:** buka form Setor, biarkan, lalu di tab lain klik Keluar dan login lagi. Kembali ke tab pertama dan klik simpan. | Muncul "Sesi telah berakhir, silakan coba lagi." atau diminta login; tidak ada transaksi ganda/aneh. | | |
| UMM-03 | **Tampilan HP:** buka aplikasi di HP (atau perkecil jendela browser selebar HP). Coba Dashboard, Setor / Tarik, daftar Nasabah, buku tabungan, Laporan. | Menu bisa dibuka lewat tombol menu, tidak ada teks terpotong, tabel bisa digeser, tombol bisa ditekan. | | |
| UMM-04 | **Mode gelap** di semua halaman di atas. | Tulisan terbaca, tidak ada teks putih di atas putih atau hitam di atas hitam. | | |
| UMM-05 | **Klik ganda:** setor R1 `1.000`, lalu klik tombol konfirmasi dua kali dengan cepat. | Hanya **satu** setoran Rp 1.000 tercatat di buku tabungan R1. | | |
| UMM-06 | **Dua teller bersamaan:** `teller` (browser 1) dan `teller2` (browser 2) menyiapkan penarikan R2 (saldo Rp 100.000) masing-masing `60.000` sampai dialog konfirmasi, lalu konfirmasi hampir bersamaan. | Hanya **satu** penarikan berhasil. Yang lain: "Saldo tidak cukup. Saldo Rp 40.000, penarikan Rp 60.000." Saldo R2 tidak pernah minus. | | |
| UMM-07 | **Nominal besar & desimal:** setor R1 `1.500,50`. | Diterima, saldo dan terbilang menampilkan desimal dengan benar (koma), atau isian tidak mengizinkan desimal; catat perilakunya. | | |
| UMM-08 | Muat ulang (F5) di tengah halaman mana pun. | Halaman tampil kembali normal, tetap login. | | |
| UMM-09 | **Rekening lembaga:** buka detail OSIS (NSB-19) → **Buka rekening**. Lihat pilihan jenis rekening, lalu pilih Tabungan Pelajar, setoran awal `50.000`, simpan. Buka lagi **Buka rekening** untuk OSIS. Lalu tutup rekening OSIS tersebut (bagian 11) dan buka rekening OSIS sekali lagi dengan setoran `50.000`. | Pilihan jenis hanya **Tabungan Pelajar** dengan keterangan "Nasabah lembaga hanya bisa membuka Tabungan Pelajar." Nomor rekening = angka dari nomor nasabah OSIS, mis. NSB-000007 → **000007**; tidak diminta NIS/NIP. Pembukaan kedua: pesan "OSIS SMKN 2 Semarang adalah nasabah lembaga dan sudah punya rekening aktif …" dan tombol **Buka rekening** tidak bisa diklik. Setelah rekening ditutup, rekening baru bisa dibuka (nomor **0000071**). | | |
| UMM-10 | **Tambahan modal (bendahara):** masih di sesi kas tanggal terakhir bagian 21. Login `bendahara`, buka **Kas → Sesi kas**, catat Saldo kas seharusnya (sebut **S**). Klik **Tambah modal**, isi nominal `200.000` dan keterangan `Uang dari brankas bendahara`, Simpan. | "Tambahan modal Rp 200.000 dicatat." Di bawah Modal awal muncul baris **Tambahan modal + Rp 200.000** dengan rincian jam · keterangan · (Bendahara). Saldo kas seharusnya menjadi **S + Rp 200.000**. Modal awal tidak berubah. | | |
| UMM-11 | **Salah catat:** login `teller`, Tambah modal `1.000.000` keterangan `Salah ketik`. Lalu klik ikon tempat sampah pada baris itu → **Hapus**. Coba juga Simpan dengan nominal `0` atau keterangan kosong. | Setelah dicatat, saldo seharusnya naik Rp 1.000.000; setelah dihapus: "Tambahan modal Rp 1.000.000 dihapus." dan saldo kembali S + Rp 200.000. Nominal 0 / keterangan kosong tidak bisa disimpan. Log aktivitas berisi "Tambahan modal dicatat" dan "Tambahan modal dihapus". | | |
| UMM-12 | Buka **Laporan kas harian** tanggal tersebut, lalu **Excel**. Lihat juga Dashboard. | Ada kelompok **Tambahan modal** (jam, keterangan, petugas, Rp 200.000) dan "Total tambahan modal Rp 200.000"; label saldo akhir menyebut "modal + tambahan modal + pemasukan − pengeluaran". Excel memuat baris yang sama. Dashboard "Saldo kas hari ini" ikut bertambah Rp 200.000. Riwayat sesi di halaman Sesi kas menampilkan "+ tambahan Rp 200.000". | | |
| UMM-13 | Tutup sesi dengan uang fisik = saldo kas seharusnya (S + Rp 200.000). | Tanda **Cocok**, sesi ditutup tanpa selisih. Tombol **Tambah modal** dan ikon hapus tidak tampil lagi; rincian tambahan modal tetap terlihat. | | |
| UMM-14 | **Ubah jenis menjadi lembaga:** buka nasabah **Budi Santoso** (R1 dan R2 aktif), klik **Ubah**, ganti jenis menjadi **Lembaga**, simpan. Ulangi dengan nasabah yang sudah aktivasi Internet Banking dan hanya punya satu Tabungan Pelajar aktif (bila ada). | Budi ditolak dengan pesan di bawah Jenis nasabah: "Tidak bisa diubah menjadi lembaga. Nasabah masih punya rekening aktif 29999999901 (Tabungan Pendidikan). …". Nasabah ber-akun IB: "… punya akun Internet Banking … Reset akun IB-nya terlebih dahulu." Data tidak berubah. | | |
| UMM-15 | Ubah OSIS (lembaga) menjadi jenis **Karyawan** (isi jenis kelamin), simpan, lalu kembalikan menjadi **Lembaga**. | Keduanya tersimpan: OSIS hanya punya satu rekening aktif Tabungan Pelajar dan tidak punya akun IB. | | |
| UMM-16 | **Ekspor rekening lembaga:** login `bendahara`, buka **Tabungan → Rekening**, cari `OSIS`, klik **Ekspor Excel**. | Baris rekening OSIS: Jenis nasabah **Lembaga**, kolom **NIS/NISN** dan **Kelas** kosong; No. nasabah dan saldo tetap terisi. Total = jumlah baris rekening OSIS. | | |

---

## 25. Komputer terdaftar

Butuh tiga jendela: **browser 1** (`PC Uji 1`), **browser 2** (`PC Uji 2`), dan satu **jendela penyamaran (incognito)** baru yang belum terdaftar. Kata sandi teller adalah `Teller2026` (dari AUTH-16).

| ID | Skenario & langkah | Hasil yang diharapkan | Hasil | Catatan |
| --- | --- | --- | --- | --- |
| PRK-01 | Browser 1: login `bendahara`, buka **Sistem → Perangkat**. | Kartu **Komputer ini** hijau: "Terdaftar sebagai PC Uji 1". Tabel berisi PC Uji 1 (bertanda **Komputer ini**) dan PC Uji 2, keduanya **Aktif**, dengan waktu terakhir dipakai, IP, tanggal daftar, dan nama Bendahara. | | |
| PRK-02 | Jendela penyamaran: login `teller`. | Ditolak: "Komputer ini belum terdaftar untuk teller. Hubungi bendahara." Tetap di halaman login. | | |
| PRK-03 | Jendela penyamaran: login `bendahara`. | Berhasil masuk ke Dashboard (bendahara tidak dibatasi). Buka Perangkat: kartu kuning "Browser ini belum terdaftar". | | |
| PRK-04 | Jendela penyamaran (masih `bendahara`): isi nama `PC Sementara`, klik **Daftarkan komputer ini**. Keluar, lalu login `teller`. | Pendaftaran berhasil; teller berhasil masuk di jendela ini. Keluar lagi. | | |
| PRK-05 | Jendela penyamaran: login `admin1`. | Berhasil masuk (admin tidak dibatasi). Menu Perangkat tidak tampil. Keluar. | | |
| PRK-06 | Browser 1 (`bendahara`), Perangkat: klik ikon pensil pada **PC Uji 2**, ubah nama menjadi `PC Teller Depan`, Simpan. Lalu coba simpan dengan nama kosong. | "Nama komputer diperbarui." Nama di tabel berubah. Nama kosong ditolak dengan pesan wajib diisi. | | |
| PRK-07 | Browser 2: login `teller`. Browser 1: klik **Nonaktifkan** (ikon larangan) pada PC Teller Depan. Browser 2: klik menu mana saja. | Browser 1: "PC Teller Depan dinonaktifkan…", status **Nonaktif**. Browser 2: teller langsung dikeluarkan ke halaman login dengan kotak merah "Komputer ini belum terdaftar untuk teller. Hubungi bendahara." | | |
| PRK-08 | Browser 2: coba login `teller` lagi. | Ditolak dengan pesan yang sama. | | |
| PRK-09 | Browser 1: klik **Aktifkan** pada PC Teller Depan. Browser 2: login `teller`. | Status kembali **Aktif**; teller berhasil masuk di browser 2. | | |
| PRK-10 | Browser 1: hapus **PC Sementara** (ikon tempat sampah → **Hapus**). Jendela penyamaran: login `teller`. | PC Sementara hilang dari tabel. Teller ditolak di jendela penyamaran. Tutup jendela penyamaran. | | |
| PRK-11 | Browser 1 (`bendahara`): buka **Sistem → Log aktivitas**. | Ada catatan "Teller ditolak: komputer tidak terdaftar" untuk percobaan PRK-02, PRK-07/08, dan PRK-10, serta perubahan perangkat (ubah nama, nonaktif/aktif). | | |

---

## 26. Pinjaman

Dikerjakan **terakhir**: pinjaman menggerakkan kas dan jurnal, sehingga angka bagian 18–20 tidak berlaku lagi setelahnya. Aturan: hanya guru/karyawan, plafon Rp 10.000.000, jasa flat 1% per bulan dari pokok, tanpa denda, satu pinjaman berjalan per orang, pencairan dan angsuran tunai lewat sesi kas.

**Persiapan:** login `bendahara`, Pengaturan → Tanggal transaksi aktif = tanggal **setelah** tanggal terakhir yang sudah dipakai (sebut **P**). Simpan, lalu buka **Kas → Sesi kas** dengan modal awal `1.000.000` dan teller piket Budi. Keluar, lalu login `teller` (kecuali disebut lain).

| ID | Skenario & langkah | Hasil yang diharapkan | Hasil | Catatan |
| --- | --- | --- | --- | --- |
| PJM-01 | (`bendahara`) Buka Pengaturan, kartu **Keuangan**. | Ada **Plafon pinjaman Rp 10.000.000**, **Jasa pinjaman per bulan 1 %**, dan **Jangka waktu maksimal pinjaman (bulan) 24**. | | |
| PJM-02 | (`teller`) Buka **Keuangan → Pinjaman**. | Tabel "Belum ada pinjaman." dan tombol **Pinjaman baru**. | | |
| PJM-03 | Klik **Pinjaman baru**. Di kolom Nasabah ketik `Budi`, lalu `OSIS`, lalu `Dedi`. | Budi (siswa) dan OSIS (lembaga) **tidak muncul**. Dedi Pratama muncul dengan keterangan "Guru". Subjudul halaman menyebut "Jasa flat 1% per bulan". | | |
| PJM-04 | Pilih Dedi, isi Pokok `500.000` dan Jangka waktu `5`. | Tabel **Jadwal angsuran** langsung berisi 5 baris: tiap baris pokok **Rp 100.000**, jasa **Rp 5.000**, angsuran **Rp 105.000**, jatuh tempo P + 1 bulan sampai P + 5 bulan. Baris total: Rp 500.000 · Rp 25.000 · Rp 525.000. | | |
| PJM-05 | Coba isi Pokok `20.000.000` dan Jangka waktu `30`. | Isian berhenti di batas: pokok paling besar Rp 10.000.000, jangka waktu paling lama 24 bulan. | | |
| PJM-06 | Isi Pokok `5.000.000`, Jangka waktu `5`, klik **Simpan & cairkan** → **Ya, cairkan**. | Ditolak: "Saldo kas tidak cukup: tersedia Rp …, dibutuhkan Rp 5.000.000." Tidak ada pinjaman tersimpan. | | |
| PJM-07 | Kembalikan Pokok `500.000`, Jangka waktu `5`, keterangan `Biaya sekolah anak`. **Simpan & cairkan** → **Ya, cairkan**. | Pindah ke halaman detail: "Pinjaman PJ-…-000001 sebesar Rp 500.000 dicairkan." Ringkasan: status **Berjalan**, total jasa Rp 25.000, angsuran per bulan Rp 105.000, sisa pokok Rp 500.000, sisa jasa Rp 25.000. Jadwal 5 baris **Belum dibayar**. Riwayat kas berisi "Pencairan pinjaman PJ-…-000001", keluar Rp 500.000. | | |
| PJM-08 | Klik **Pinjaman baru** lagi dan pilih Dedi. | Pilihan Dedi bertanda "pinjaman berjalan PJ-…-000001", muncul peringatan kuning "masih punya pinjaman berjalan", dan tombol **Simpan & cairkan** tidak bisa diklik. | | |
| PJM-09 | Buka detail PJ-…-000001. Di **Bayar angsuran**, isi `2`, klik **Terima angsuran** → **Ya, terima**. | Total diterima Rp 210.000. "Angsuran AP-…-000001 sebesar Rp 210.000 diterima." Angsuran ke-1 dan ke-2 **Lunas** dengan tanggal P dan nomor AP-…-000001. Sisa pokok Rp 300.000, sisa jasa Rp 15.000. | | |
| PJM-10 | (`bendahara`) Di detail PJ-…-000001 klik **Jurnal pencairan**. Lalu buka **Keuangan → Jurnal umum** dan buka jurnal "AP-…-000001". | Pencairan: D 1-201 Piutang pinjaman Rp 500.000 / K 1-101 Kas Rp 500.000, sumber bertaut ke "Pinjaman PJ-…-000001". Angsuran: D Kas Rp 210.000 / K Piutang pinjaman Rp 200.000 / K 4-102 Pendapatan jasa pinjaman Rp 10.000. Kedua jurnal tidak punya tombol **Koreksi** (dikoreksi lewat pembatalan di menu Pinjaman). | | |
| PJM-11 | (`teller`) Detail PJ-…-000001: **Batalkan pembayaran terakhir**, alasan `Uji batal`, **Ya, batalkan**. | "Pembayaran angsuran sebesar Rp 210.000 dibatalkan." Angsuran 1–2 kembali **Belum dibayar**. Di Riwayat kas, angsuran AP-…-000001 tercoret bertanda **Dibatalkan** dan ada baris Pembatalan keluar Rp 210.000. | | |
| PJM-12 | Bayar angsuran `5` (semua). | Total Rp 525.000. "… diterima. Pinjaman PJ-…-000001 lunas." Status **Lunas**, sisa pokok Rp 0, kartu Bayar angsuran hilang. | | |
| PJM-13 | Pinjaman baru untuk **Eko**: pokok `300.000`, 3 bulan, cairkan. Di detailnya klik **Batalkan pinjaman**, alasan `Salah input`. | Jadwal 3 × Rp 103.000. Setelah dibatalkan: "Pinjaman PJ-…-000002 dibatalkan; uang pinjaman kembali ke kas." Status **Dibatalkan**, kotak merah berisi alasan dan nama petugas, tombol bayar dan batal tidak tampil. | | |
| PJM-14 | Pinjaman baru untuk **Dedi** (sudah lunas, jadi boleh lagi): pokok `100.000`, 2 bulan, cairkan. Lalu (`bendahara`) ubah Tanggal transaksi aktif = **P + 1 bulan + 1 hari**, buka detail PJ-…-000003 dan daftar Pinjaman. | Pinjaman PJ-…-000003 tersimpan. Setelah tanggal diubah: angsuran ke-1 bertanda **Terlambat** (merah); di daftar, kolom Jatuh tempo berikutnya bertanda **Terlambat**. Kembalikan Tanggal transaksi aktif ke **P**. | | |
| PJM-15 | (`bendahara`) Ubah Jasa pinjaman per bulan menjadi `2`, Simpan. Buka detail PJ-…-000001 dan PJ-…-000003, lalu buka Pinjaman baru. Kembalikan ke `1`. | Pinjaman lama tetap **1% per bulan** dengan angka jadwal yang sama. Halaman Pinjaman baru menyebut "Jasa flat 2% per bulan" selama pengaturan 2. | | |
| PJM-16 | Buka daftar Pinjaman: cari `Eko`, lalu filter status **Lunas**. | Pencarian hanya menampilkan PJ-…-000002 (**Dibatalkan**). Filter Lunas hanya PJ-…-000001. | | |
| PJM-17 | Buka **Laporan kas harian** tanggal P. | Pemasukan: **Angsuran pinjaman** Rp 735.000 (2 transaksi) dan Koreksi & pembatalan Rp 300.000. Pengeluaran: **Pencairan pinjaman** Rp 900.000 (3 transaksi) dan Koreksi & pembatalan Rp 210.000. Saldo kas akhir **Rp 925.000**. | | |
| PJM-18 | Tutup sesi kas P dengan uang fisik `925.000`. | Tanda **Cocok**, sesi ditutup tanpa selisih. Setelah ditutup, tombol Terima angsuran ditolak dengan pesan sesi kas sudah ditutup. | | |

---

## 27. Impor data sistem lama

Dikerjakan di **database terpisah yang masih kosong** (tanpa data dari bagian 1–26), karena impor ditolak bila NISN atau nomor rekening sudah ada. Gunakan dua file uji berisi **data palsu** di folder `docs/qa/`: `impor_uji.xlsx` (format sama dengan file sistem lama, tanpa error) dan `impor_salah.xlsx` (berisi kesalahan). Jangan memakai file data siswa asli untuk pengujian. Login `bendahara`.

| ID | Skenario & langkah | Hasil yang diharapkan | Hasil | Catatan |
| --- | --- | --- | --- | --- |
| IMP-01 | Buka **Data Master → Nasabah**. | Ada tombol **Impor dari Excel**. Sebagai `teller` dan `admin1` tombol ini tidak ada, dan alamat `/nasabah/impor` menampilkan 403. | | |
| IMP-02 | Klik **Impor dari Excel**. | Halaman "Impor data sistem lama". Tanggal saldo awal terisi **30/10/2026**. Tombol Periksa tidak bisa diklik sebelum file dipilih. | | |
| IMP-03 | Pilih `impor_salah.xlsx`, klik **Periksa**. | **Error (6)**: baris 2 "Nomor rekening (nipd) 26001 dipakai lebih dari satu baris: 2, 3.", baris 4 saldo "-5" tidak valid, baris 5 jenis nasabah "Alumni" tidak dikenal, baris 6 jenis rekening "Tabungan Haji" tidak ada di sistem, baris 7 "Siswa wajib punya NISN.", baris 8 "Nasabah lembaga hanya bisa punya rekening Tabungan Pelajar, bukan Tabungan Wisata." Tombol **Impor sekarang** tidak bisa diklik. Daftar Nasabah masih kosong. | | |
| IMP-04 | Pilih file `.csv` atau file lain, klik Periksa. | Ditolak: file Excel harus berformat xlsx. | | |
| IMP-05 | Pilih `impor_uji.xlsx`, klik **Periksa**. | Ringkasan: **9** baris, **7** nasabah (Siswa 3, Guru 1, Lembaga 2, Karyawan 1), **9** rekening (Pelajar 5 Rp 4.180.000, Wisata 2 Rp 55.000, Wisuda 1 Rp 0, Foto Katalog 1 Rp 700.000), total **Rp 4.935.000**. **Error (0)** "Tidak ada error. Data siap diimpor." **Peringatan (3)**: baris 4 kelas berbeda dengan baris Pelajar, baris 6 tidak punya rekening Tabungan Pelajar, baris 9 nama sama dengan baris 8. | | |
| IMP-06 | Klik **Impor sekarang** → **Ya, impor**. | Pindah ke daftar Nasabah: "Impor selesai: 7 nasabah, 9 rekening, saldo Rp 4.935.000 (jurnal JU-…)." | | |
| IMP-07 | Buka nasabah **Budi Santoso (contoh)**, lalu **Dedi Pratama**. | Budi: satu nasabah dengan 3 rekening: **25001** (Pelajar Rp 150.000), **42001** (Wisata Rp 50.000), **429999999901** (Wisuda Rp 0, nipd kosong → 42 + NISN). Kelas X AKL 1, NIS 25001, jenis kelamin kosong. Dedi: nama tanpa "(TAB WISATA)", kelas kosong, hanya rekening Wisata 42002. Ada dua lembaga Kas Kelas Contoh terpisah. | | |
| IMP-08 | Buka salah satu rekening hasil impor. | Saldo sesuai Excel dengan catatan "Termasuk saldo awal migrasi Rp … per 30 Oktober 2026". Tabel Mutasi kosong (saldo awal bukan transaksi). Setoran berikutnya menambah saldo dengan benar. | | |
| IMP-09 | Buka **Laporan keuangan → Neraca** per 30-10-2026, lalu **Jurnal umum**. | Kas = Simpanan tabungan nasabah = **Rp 4.935.000**; neraca seimbang. Ada satu jurnal "Saldo awal migrasi sistem lama (9 rekening)": D 1-101 Kas / K 2-101 Simpanan. Laporan kas harian 30-10-2026 tidak berisi transaksi. | | |
| IMP-10 | Buka lagi Impor dari Excel, pilih `impor_uji.xlsx`, Periksa. | Error berisi "… sudah ada di sistem" / "… sudah terdaftar sebagai nasabah"; tombol Impor sekarang tidak bisa diklik. Data tidak bertambah. | | |
| IMP-11 | Buka **Sistem → Log aktivitas**. | Ada satu catatan "Impor data nasabah sistem lama" oleh Bendahara (bukan ribuan catatan per nasabah). | | |

---

## 28. Akun Internet Banking (panel)

Pengujian sisi panel untuk akun Internet Banking nasabah dan isian alamat/wali baru. Aplikasi Internet Banking (`provita-ib`) diuji terpisah dengan dokumennya sendiri. Login `teller`.

| ID | Skenario & langkah | Hasil yang diharapkan | Hasil | Catatan |
| --- | --- | --- | --- | --- |
| IBP-01 | Buka detail nasabah siswa **Budi Santoso**. | Kartu **Internet Banking**: tag **Belum aktivasi** dan keterangan "Nasabah mengaktivasi sendiri … dengan **NISN** {NISN Budi} dan salah satu nomor rekeningnya, lalu login memakai No. HP." Tidak ada tombol reset. | | |
| IBP-02 | Buka detail nasabah guru atau karyawan. | Keterangan aktivasi memakai **No. nasabah** (NSB-…), bukan NISN. | | |
| IBP-03 | Aktivasi Budi lewat aplikasi IB (atau `/docs/api` → *Try it out*: `csrf-cookie` → `aktivasi/cek` dengan NISN + nomor rekening Budi → `aktivasi` dengan No. HP `081311112222`). Muat ulang detail Budi. | Kartu berubah: **Aktif**, No. HP login `081311112222`, tanggal diaktivasi hari ini, login terakhir "belum pernah". Tombol **Reset akun IB** muncul. | | |
| IBP-04 | Klik **Reset akun IB** → **Ya, reset**. | "Akun Internet Banking Budi Santoso direset. Nasabah perlu aktivasi ulang." Kartu kembali **Belum aktivasi**. Bila Budi sedang login di IB, permintaan berikutnya ditolak (keluar). Login dengan `081311112222` gagal; aktivasi ulang dengan NISN + rekening berhasil. | | |
| IBP-05 | Sebagai `admin1`, buka detail nasabah yang sudah aktivasi (atau kirim `POST /nasabah/{id}/reset-akun-ib`). | Tombol Reset akun IB tidak tampil; permintaan langsung ditolak 403. | | |
| IBP-06 | Buka **Log aktivitas**. | Ada "Aktivasi Internet Banking" (penyebab akun nasabah) dan "Akun Internet Banking direset petugas (wajib aktivasi ulang)" dengan nama petugas. | | |
| IBP-07 | Ubah nasabah **Budi**: bagian Kontak kini berisi Alamat (jalan), RT, RW, Kelurahan/desa, Kecamatan, Kota/kabupaten, Kode pos, Nama orang tua/wali, Hubungan, Nomor HP orang tua/wali. Isi `Jl. Melati 5`, RT `3`, RW `7`, `Karangkidul`, `Semarang Tengah`, `Kota Semarang`, `50136`, wali `Slamet` / Ayah / `081298765432`. Simpan. | "Data nasabah berhasil diperbarui." Detail menampilkan Alamat "Jl. Melati 5, RT 3/RW 7, Kel. Karangkidul, Kec. Semarang Tengah, Kota Semarang 50136" dan Orang tua/wali "Slamet (Ayah) 081298765432". | | |
| IBP-08 | Ubah lagi: Kode pos `501`, RT `1234`. Simpan. | Ditolak dengan pesan di bawah Kode pos dan RT. | | |
| IBP-09 | Buka nasabah hasil impor/lama yang hanya punya alamat satu baris, klik Ubah. | Isian Alamat (jalan) terisi alamat lama, sehingga tidak hilang saat disimpan. | | |
| IBP-10 | Setelah Budi aktivasi, ubah **Nomor HP** Budi di form Ubah nasabah. | Data nasabah tersimpan, tetapi **No. HP login** di kartu Internet Banking tidak berubah (No. HP login hanya diganti nasabah dari menu profil IB atau lewat reset akun). | | |
| IBP-11 | Buka detail nasabah siswa aktif yang belum aktivasi, lalu klik **Terbitkan kode aktivasi**. | Jendela menampilkan kode `XXXX-XXXX` dan tanggal berlaku (14 hari). **Cetak slip** membuka PDF berisi nama, kelas, NISN, kode, langkah, dan tanggal berlaku. Setelah ditutup, status **Kode berlaku sampai …** tampil tetapi kodenya tidak bisa dilihat lagi, juga setelah tombol Kembali/Muat ulang. | | |
| IBP-12 | Klik **Terbitkan kode baru** pada nasabah yang sama. | Muncul peringatan bahwa kode lama langsung hangus. **Batal** tidak mengubah apa pun; **Ya, terbitkan baru** menampilkan kode baru. | | |
| IBP-13 | Buka nasabah yang sudah aktivasi dan nasabah nonaktif. | Tidak ada tombol terbitkan kode. | | |
| IBP-14 | **Nasabah → Kode aktivasi**, pilih dua kelas, biarkan **Lewati siswa tersebut**, klik **Terbitkan … kode**. | Jumlah kode = belum aktivasi dikurangi yang masih punya kode. PDF berisi 10 slip per halaman A4, urut kelas lalu nama, garis potong terlihat. | | |
| IBP-15 | Pilih kelas yang sama, pilih **Terbitkan kode baru untuk semua**. | Konfirmasi menyebut jumlah kode yang akan hangus. Slip lama tidak bisa dipakai lagi. | | |
| IBP-16 | *(Saklar `IB_KODE_AKTIVASI_WAJIB=true`)* Aktivasi dengan kode kosong, kode salah, lalu kode benar (huruf kecil, tanpa strip). | Kosong: "Kode aktivasi wajib diisi. Minta kode ke teller Bank Mini." Salah: "Data aktivasi tidak cocok. Periksa NISN/No. nasabah, nomor rekening, dan kode aktivasi." Benar: berhasil. | | |
| IBP-17 | *(Saklar menyala)* Reset akun IB nasabah dari IBP-16, lalu aktivasi lagi dengan kode yang sama. | Pesan reset menyebut "dengan kode aktivasi baru". Kode lama ditolak, status panel **Kode sudah dipakai**; kode baru dari teller diterima. | | |
| IBP-18 | Sebagai `bendahara`, buka **Log aktivitas**. Sebagai `admin1`, buka `/nasabah/kode-aktivasi`. | Penerbitan (satuan dan massal) dan pemakaian kode tercatat dengan nama petugas, tanpa kodenya. `admin1` mendapat 403. | | |
| IBP-19 | Buka detail OSIS (lembaga). | Kartu **Internet Banking**: tag **Tidak tersedia untuk lembaga** dan keterangan "Internet Banking dan aplikasi mobile tidak tersedia untuk nasabah lembaga." Tidak ada tombol terbitkan kode aktivasi. | | |
| IBP-20 | Aktivasi OSIS lewat aplikasi IB (atau `/docs/api`): No. nasabah OSIS + nomor rekening **orang lain**, lalu + nomor rekening OSIS yang benar. | Rekening salah: pesan biasa "NISN/No. nasabah atau nomor rekening tidak cocok." Data benar: "Internet Banking dan aplikasi mobile tidak tersedia untuk nasabah lembaga. Hubungi teller Bank Mini." dan tidak bisa lanjut ke langkah 2. | | |
| IBP-21 | *(Developer, di server uji)* `php artisan lembaga:periksa`, lalu `php artisan lembaga:periksa --hapus-akun-ib` → **yes**. | Laporan tiga bagian (rekening lembaga bermasalah dengan saldo, akun IB/token/kode lembaga, autodebet lembaga) dengan total. Penghapusan hanya mengenai akun IB, token, dan kode lembaga; rekening dan saldo tidak berubah; Log aktivitas berisi "Akun Internet Banking nasabah lembaga dihapus" per akun. Dijalankan lagi: "Tidak ada … yang perlu dihapus." | | |

---

## 29. Ringkasan hasil

| Bagian | Jumlah skenario | ✅ | ❌ | ⏭️ |
| --- | --- | --- | --- | --- |
| 1. Login & kata sandi | 18 | | | |
| 2. Pengaturan | 7 | | | |
| 3. Pengguna | 15 | | | |
| 4. Jenis rekening | 10 | | | |
| 5. Nasabah | 20 | | | |
| 6. Daftar siswa | 8 | | | |
| 7. Sesi kas (buka) | 7 | | | |
| 8. Buka rekening | 17 | | | |
| 9. Setor & tarik | 14 | | | |
| 10. Koreksi transaksi | 6 | | | |
| 11. Tutup rekening & ekspor rekening | 14 | | | |
| 12. Cetak buku tabungan | 12 | | | |
| 13. Penerimaan kas | 11 | | | |
| 14. Pengeluaran kas | 5 | | | |
| 15. Pembatalan bukti kas | 7 | | | |
| 16. Bagan akun | 9 | | | |
| 17. Jurnal umum | 14 | | | |
| 18. Laporan keuangan | 12 | | | |
| 19. Dashboard | 11 | | | |
| 20. Tutup sesi kas & laporan kas harian | 10 | | | |
| 21. Autodebet | 16 | | | |
| 22. Log aktivitas | 8 | | | |
| 23. Hak akses | 10 | | | |
| 24. Uji umum & ketahanan | 16 | | | |
| 25. Komputer terdaftar | 11 | | | |
| 26. Pinjaman | 18 | | | |
| 27. Impor data sistem lama | 11 | | | |
| 28. Akun Internet Banking (panel) | 21 | | | |
| **Total** | **338** | | | |

**Daftar bug ditemukan**

| No | ID skenario | Ringkasan masalah | Tingkat (tinggi/sedang/rendah) | Screenshot |
| --- | --- | --- | --- | --- |
| 1 | | | | |
| 2 | | | | |
| 3 | | | | |

**Pengesahan**

| | Nama | Tanggal | Tanda tangan |
| --- | --- | --- | --- |
| Tester | | | |
| Bendahara | | | |
| Developer | | | |
