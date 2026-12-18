# API Internet Banking Nasabah

API **hanya baca** untuk frontend `provita-ib` (Vue 3) di `ib.<domain>` dan aplikasi mobile. Nasabah **mengaktivasi akun sendiri** (NISN/No. nasabah + nomor rekening, lalu mengisi data pribadi, No. HP, dan password), kemudian **login dengan No. HP** untuk melihat saldo, mutasi, dan mengunduh rekening koran PDF.

**Tidak tersedia untuk nasabah lembaga** (OSIS, koperasi, kas kelas, dll.), termasuk akun lembaga yang sudah ada: lihat [Nasabah lembaga](#nasabah-lembaga).

> **Aplikasi mobile, mulai dari [Aplikasi mobile](#aplikasi-mobile-bearer-token).**
>
> **Frontend web, mulai dari [Perubahan untuk frontend](#perubahan-untuk-frontend-v2) dan [Panduan layar](#panduan-layar-frontend).**

- **Swagger / OpenAPI:** halaman publik **`/docs/api`** (Swagger UI, bisa *Try it out*), spesifikasi di [`docs/openapi/nasabah.yaml`](openapi/nasabah.yaml) (juga di `/docs/api/openapi.yaml`). Test `tests/Feature/OpenApiTest.php` menjaga spesifikasi tetap sinkron dengan route & respons.
- **Base URL:** `https://api.<domain>/api/v1`
- **Autentikasi:** web memakai Laravel Sanctum mode SPA (cookie sesi + CSRF); aplikasi mobile memakai Bearer token. Keduanya guard `nasabah`, terpisah dari login petugas.
- **Nominal:** selalu string desimal 2 digit (`"1250000.00"`), tidak pernah float.
- **ID:** UUID.
- **Waktu:** ISO 8601 dengan zona `+07:00`.

## Konfigurasi `.env`

| Variabel | Contoh produksi | Lokal | Keterangan |
| --- | --- | --- | --- |
| `IB_URL` | `https://ib.bankprovita.sch.id` | `http://localhost:5173` | Origin frontend yang diizinkan CORS |
| `SANCTUM_STATEFUL_DOMAINS` | `ib.bankprovita.sch.id` | `localhost:5173` | Origin yang mendapat sesi cookie |
| `IB_SESSION_DOMAIN` | `.bankprovita.sch.id` | (kosong) | Domain induk agar cookie `XSRF-TOKEN` terbaca dari `ib.` |
| `IB_SESSION_COOKIE` | `provita_ib_session` | sama | Nama cookie sesi nasabah, berbeda dengan sesi panel |
| `IB_SESSION_LIFETIME` | `15` | `15` | Menit; frontend auto-logout setelah 10 menit diam |
| `IB_TOKEN_HARI` | `30` | `30` | Hari; masa berlaku Bearer token aplikasi mobile sejak login |
| `IB_KODE_AKTIVASI_WAJIB` | `false`, lalu `true` | `false` | Saklar [kode aktivasi](#kode-aktivasi); nyalakan setelah semua frontend punya kolom kode |
| `IB_KODE_AKTIVASI_HARI` | `14` | `14` | Masa berlaku kode aktivasi (sampai akhir hari ke-14) |
| `IB_AKTIVASI_MAKS_GAGAL`, `IB_AKTIVASI_MENIT_GAGAL` | `15`, `5` | sama | Batas gagal `aktivasi/cek` per identitas dari semua IP, hanya saat kode wajib |
| `IB_LOGIN_MAKS_GAGAL`, `IB_LOGIN_MENIT_GAGAL` | `20`, `60` | sama | Batas gagal login per No. HP dari semua IP, dan salah password per akun |
| `SESSION_SECURE_COOKIE` | `true` | `false` | Cookie hanya lewat HTTPS |

Agar *Try it out* di `/docs/api` bisa aktivasi/login, host API juga dicantumkan di `SANCTUM_STATEFUL_DOMAINS` (mis. `ib.<domain>,api.<domain>`). Permintaan dari origin yang tidak terdaftar tidak mendapat sesi: login web dijawab `419`, aktivasi hanya bisa lewat `aktivasi_token`, dan endpoint lain `401` kecuali membawa Bearer token.

Sesi nasabah memakai cookie sendiri (`GunakanSesiNasabah`), sehingga:
- logout Internet Banking tidak mengeluarkan petugas dari panel;
- sesi panel tetap 120 menit.

Cookie bersifat `HttpOnly` dan `SameSite=Lax`.

**Frontend `provita-ib`:**

```
VITE_API_URL=https://api.<domain>   # origin saja; lokal: http://localhost:8000
VITE_USE_MOCK=false
```

> `VITE_API_URL` diisi **origin saja, tanpa `/api/v1`**: provita-ib menambahkan `VITE_API_PREFIX` (`/api/v1`) sendiri untuk endpoint, dan mengambil CSRF cookie dari `/sanctum/csrf-cookie` di root.

**Header dari frontend:**
- `Accept: application/json`
- `X-Requested-With: XMLHttpRequest`
- `X-XSRF-TOKEN` (otomatis dari cookie `XSRF-TOKEN`; axios `withCredentials` + `withXSRFToken`)

## Aplikasi mobile (Bearer token)

Tidak memakai cookie, CSRF, maupun header `Origin`. Semua permintaan mengirim `Accept: application/json`, **termasuk unduhan PDF**; tanpa header itu error validasi dijawab `302` ke halaman web, bukan JSON.

```
POST /nasabah/aktivasi/cek   { identitas, no_rekening, kode_aktivasi } → data.aktivasi_token
POST /nasabah/aktivasi       { aktivasi_token, ...data pribadi }       → 201
POST /nasabah/token          { no_hp, password, device_name }          → 201 data.token
GET  /nasabah/me             Authorization: Bearer <token>
```

**Login** — `POST /nasabah/token` `{ "no_hp": "081234567890", "password": "Provita2026", "device_name": "Samsung A15" }`

```json
{ "data": { "token": "12|Xk3m…", "kedaluwarsa": "2027-01-16T08:00:00+07:00", "nasabah": { "…": "sama dengan Me" } } }
```

- `device_name` (wajib, maks. 100) tampil di riwayat login.
- Gagal `422` dan `429` sama persis dengan [Login](#login); kedua batas gagal dihitung **bersama** login web.
- Token berlaku 30 hari sejak login (`IB_TOKEN_HARI`), tidak diperpanjang otomatis.

**Logout** — `DELETE /nasabah/token` → `204`, hanya token itu yang dicabut. `POST /nasabah/logout` dengan Bearer token berefek sama. Dari sesi web, `DELETE /nasabah/token` dijawab `400`.

**Token menjadi `401`** bila kedaluwarsa, dicabut, akun/nasabah dinonaktifkan, nasabahnya lembaga, akun dihapus nasabah atau direset teller, atau password diganti dari perangkat lain. Ganti password lewat token mempertahankan token itu dan mencabut token lain serta semua sesi web; ganti password dari web mencabut semua token.

**Aktivasi tanpa sesi** — `aktivasi/cek` menambahkan `aktivasi_token` di `data`. Kirim kembali di `POST /nasabah/aktivasi` bersama field langkah 2 yang biasa.
- Berlaku 15 menit dan sekali pakai; validasi gagal (`422`) tidak menghanguskannya.
- Salah, kedaluwarsa, atau sudah dipakai → `403 VERIFIKASI_DIPERLUKAN`. Field `aktivasi_token` tidak dikirim sama sekali → `419`.
- Sesi web tidak pernah mendapat `aktivasi_token`, dan field itu diabaikan pada permintaan dengan sesi.

**Pemisahan token:** token nasabah ditolak di semua route `auth:sanctum` (API petugas), dan token petugas (`POST /auth/token`) ditolak di `/nasabah/*`.

## Nasabah lembaga

Internet Banking dan aplikasi mobile tidak tersedia untuk nasabah berjenis lembaga. Klien yang sudah ada tidak perlu diubah:

| Situasi | Respons |
| --- | --- |
| `aktivasi/cek`, identitas + rekening (+ kode bila wajib) cocok | `422` `errors.identitas`: "Internet Banking dan aplikasi mobile tidak tersedia untuk nasabah lembaga. Hubungi teller Bank Mini.". Bila ada yang tidak cocok, respons gagal biasa yang sama dengan nasabah lain |
| `aktivasi` (langkah 2) setelah nasabah menjadi lembaga | `403 VERIFIKASI_DIPERLUKAN` |
| `login` / `token` dengan akun lembaga lama | `422` "No. HP atau password salah.", sama persis dengan password salah |
| Sesi cookie atau Bearer token lembaga yang sudah ada | `401` di request berikutnya |

Teller tidak bisa menerbitkan kode aktivasi untuk lembaga. Akun, token, dan kode lembaga yang dibuat sebelum aturan ini dihapus dengan `php artisan lembaga:periksa --hapus-akun-ib` (lihat README, *Merilis aturan lembaga*).

## Perubahan untuk frontend (v2)

Versi ini **mengganti** alur login lama. Yang perlu diubah di `provita-ib`:

| Lama | Baru |
| --- | --- |
| Akun dibuat teller, password awal di slip | Nasabah **aktivasi sendiri**: `POST /nasabah/aktivasi/cek` → `POST /nasabah/aktivasi` |
| `POST /nasabah/login` `{ nis, password }` | `POST /nasabah/login` **`{ no_hp, password }`**; error ada di `errors.no_hp` |
| Onboarding: 403 `WAJIB_GANTI_PASSWORD` / `WAJIB_LENGKAPI_DATA` | **Dihapus.** Setelah login semua endpoint langsung bisa dipakai |
| `me.wajib_ganti_password`, `me.profil_lengkap` | **Dihapus.** `me.no_hp` ditambahkan |
| `PUT /nasabah/profil` menerima `no_hp` & wajib `persetujuan` | `no_hp` **diabaikan**, `persetujuan` tidak dikirim lagi |
| — | **Baru:** `PUT /nasabah/no-hp` untuk ganti No. HP login |
| Halaman "Ganti password wajib" & "Lengkapi data wajib" | Diganti halaman **Aktivasi** (2 langkah). Ganti password tetap ada di menu profil |

## Panduan layar frontend

```
Login ──"Belum punya akun? Aktivasi"──▶ Aktivasi 1 ──▶ Aktivasi 2 ──▶ Login (No. HP terisi) ──▶ Beranda
  ▲                                     (cek)          (simpan)
  └──────────── 409 SUDAH_AKTIVASI ──────┘
```

Sebelum memanggil endpoint `POST` pertama, panggil `GET /sanctum/csrf-cookie`. Bila menerima `419`, panggil ulang lalu ulangi permintaan.

### 1. Halaman Login
- Field: **No. HP** (`inputmode="tel"`, placeholder `08xxxxxxxxxx`) dan **Password**.
- Kirim `POST /nasabah/login` `{ no_hp, password }`. No. HP boleh `08…`, `62…`, atau `+62 …`.
- `200` → simpan `data` (Me), ke beranda.
- `422` → tampilkan `errors.no_hp[0]` ("No. HP atau password salah.") dan `sisa_percobaan`.
- `429` → hitung mundur `retry_after` detik, tombol nonaktif.
- Tautan **"Belum punya akun? Aktivasi di sini"** ke halaman Aktivasi, dan teks kecil **"Lupa password atau ganti nomor? Hubungi teller Bank Mini."**

### 2. Aktivasi langkah 1 — Verifikasi
- Field: **NISN / No. Nasabah**, **Nomor Rekening**, dan **Kode aktivasi**. Bantuan: *"Siswa: NISN. Guru/karyawan: No. nasabah dari teller (mis. NSB-000123)."*
- `POST /nasabah/aktivasi/cek` `{ identitas, no_rekening }`.
- `200` → tampilkan konfirmasi **"Apakah ini Anda? {nama} – {kelas}"**, simpan `wajib_wali` & `berlaku_sampai`, lanjut ke langkah 2.
- `409 SUDAH_AKTIVASI` → tampilkan `message`, tombol ke halaman Login.
- `422` → `errors.identitas[0]` + `sisa_percobaan` (bila ada). `429` → hitung mundur. Nasabah lembaga juga dijawab `422` `errors.identitas` (tanpa `sisa_percobaan`), jadi tidak perlu penanganan khusus.
- Field **Kode aktivasi** (`kode_aktivasi`, tampilan `XXXX-XXXX`). Bantuan: *"Minta kode ke teller Bank Mini."* Kirim apa adanya; jangan diwajibkan di frontend selama saklar server mati. `422` dengan `errors.kode_aktivasi[0]` → tampilkan di field ini.

### 3. Aktivasi langkah 2 — Data pribadi, No. HP, password
- **Kotak info di atas form:** *"No. HP yang Anda isi akan menjadi **ID login** Internet Banking. Pastikan nomor aktif dan milik Anda sendiri."*
- Tampilkan sisa waktu dari `berlaku_sampai` (15 menit).
- Field data pribadi = tabel [Profil](#profil); data wali **wajib bila `wajib_wali = true`**.
- Field tambahan: `no_hp`, `no_hp_confirmation` (ulangi), `password`, `password_confirmation`, checkbox `persetujuan`.
- Tampilkan aturan password: min. 8 karakter, huruf dan angka, bukan NISN/NIS/No. HP/nomor rekening.
- `POST /nasabah/aktivasi`.
- `201` → tampilkan `message`, arahkan ke Login dengan `no_hp = data.no_hp` terisi.
- `422` → tampilkan error per field (`errors.<field>[0]`).
- `403 VERIFIKASI_DIPERLUKAN` → sesi aktivasi habis; kembali ke langkah 1 dengan pesan `message`.
- `409 SUDAH_AKTIVASI` → ke Login.

### 4. Menu profil
- **Data pribadi:** `GET`/`PUT /nasabah/profil`. No. HP tampil **hanya baca** dengan tombol "Ganti No. HP".
- **Ganti No. HP:** form `password` (saat ini), `no_hp`, `no_hp_confirmation` → `PUT /nasabah/no-hp`. `200` → perbarui `me.no_hp`, tampilkan `message`.
- **Ganti password:** `PUT /nasabah/password` (tidak wajib lagi).
- **Hapus akun:** form `password` (saat ini) dengan konfirmasi → `POST /nasabah/akun/hapus`. `200` → tampilkan `message`, buang token/status login, ke halaman Login.

## Endpoint

| # | Method & path | Kegunaan | Akses |
| --- | --- | --- | --- |
| 1 | `GET /sanctum/csrf-cookie` | Ambil cookie CSRF | publik |
| 2 | `POST /nasabah/aktivasi/cek` | Aktivasi 1: NISN/No. nasabah + rekening | publik |
| 3 | `POST /nasabah/aktivasi` | Aktivasi 2: data pribadi + No. HP + password | publik, setelah #2 |
| 4 | `POST /nasabah/login` | Login No. HP + password | publik |
| 5 | `POST /nasabah/logout` | Keluar (`204`) | login |
| 6 | `GET /nasabah/me` | Data nasabah yang login | login |
| 7 | `PUT /nasabah/password` | Ganti password | login |
| 8 | `PUT /nasabah/no-hp` | Ganti No. HP login | login |
| 9 | `GET /nasabah/profil` | Data pribadi + 10 riwayat login | login |
| 10 | `PUT /nasabah/profil` | Ubah data pribadi | login |
| 11 | `GET /nasabah/rekening` | Daftar rekening + saldo | login |
| 12 | `GET /nasabah/rekening/{id}` | Detail rekening | login |
| 13 | `GET /nasabah/rekening/{id}/mutasi` | Mutasi + ringkasan periode | login |
| 14 | `GET /nasabah/rekening/{id}/mutasi.pdf` | PDF rekening koran | login |
| 15 | `GET /nasabah/mutasi/terakhir` | Transaksi terakhir semua rekening | login |
| 16 | `POST /nasabah/token` | Login aplikasi mobile | publik |
| 17 | `DELETE /nasabah/token` | Cabut token yang dipakai (`204`) | token |
| 18 | `POST /nasabah/akun/hapus` | Hapus akun login sendiri | login |

"Login" berarti sesi web **atau** Bearer token.

### Aktivasi

**Langkah 1** — `POST /nasabah/aktivasi/cek`

```json
{ "identitas": "0090025039", "no_rekening": "25039", "kode_aktivasi": "K7QM-4XWP" }
```

- `identitas`: **NISN** untuk siswa; **No. nasabah** untuk guru/karyawan (`NSB-000123`, awalan `NSB-` boleh tidak ditulis, huruf besar/kecil bebas).
- `no_rekening`: salah satu rekening milik nasabah yang belum ditutup.
- `kode_aktivasi`: lihat [Kode aktivasi](#kode-aktivasi); diabaikan selama saklar server mati.
- **Berhasil `200`:**

```json
{ "data": { "nama": "Ayu Lestari", "kelas": "X AKL 1", "jenis_nasabah": "siswa", "wajib_wali": true,
            "berlaku_sampai": "2026-11-12T09:15:00+07:00" } }
```

- **Gagal `422`** (pesan selalu sama untuk identitas salah, rekening milik orang lain/ditutup, atau nasabah nonaktif):

```json
{ "message": "NISN/No. nasabah atau nomor rekening tidak cocok.",
  "errors": { "identitas": ["NISN/No. nasabah atau nomor rekening tidak cocok."] }, "sisa_percobaan": 4 }
```

- **`409`:** `{ "message": "Akun sudah diaktivasi. …", "kode": "SUDAH_AKTIVASI" }`.
- **Nasabah lembaga `422`**, hanya bila identitas, rekening, dan kode (saat [wajib](#kode-aktivasi)) cocok, termasuk lembaga yang masih punya akun lama (bukan `409`):

```json
{ "message": "Internet Banking dan aplikasi mobile tidak tersedia untuk nasabah lembaga. Hubungi teller Bank Mini.",
  "errors": { "identitas": ["Internet Banking dan aplikasi mobile tidak tersedia untuk nasabah lembaga. Hubungi teller Bank Mini."] } }
```

- **Batas:** 5 gagal per menit per identitas + IP → `429` + `Retry-After`. Respons lembaga dihitung seperti verifikasi berhasil (menghapus hitungan gagal).

#### Kode aktivasi

Kode dari teller, sekali pakai. Saklar server `IB_KODE_AKTIVASI_WAJIB` menentukan apakah kode diperiksa:

- **`false`:** `kode_aktivasi` boleh kosong dan diabaikan. Semua respons seperti di atas.
- **`true`:** kode wajib.
  - Format 8 karakter dari `ABCDEFGHJKMNPQRSTUVWXYZ23456789`, ditampilkan `XXXX-XXXX`. Spasi, tanda hubung, dan besar/kecil huruf diabaikan.
  - **Kode kosong `422`**, apa pun identitasnya dan tanpa mengurangi `sisa_percobaan`: `errors.kode_aktivasi: ["Kode aktivasi wajib diisi. Minta kode ke teller Bank Mini."]`.
  - **Identitas, rekening, atau kode salah, kode kedaluwarsa, terpakai, atau milik orang lain `422`**, selalu sama:

```json
{ "message": "Data aktivasi tidak cocok. Periksa NISN/No. nasabah, nomor rekening, dan kode aktivasi.",
  "errors": { "identitas": ["Data aktivasi tidak cocok. Periksa NISN/No. nasabah, nomor rekening, dan kode aktivasi."] }, "sisa_percobaan": 4 }
```

  - **`409 SUDAH_AKTIVASI`** bila identitas + rekening cocok dan akunnya sudah ada, apa pun kodenya.
  - **Batas tambahan:** 15 gagal per 5 menit per identitas dari semua IP → `429`. `sisa_percobaan` mengikuti batas yang paling dekat habis.

Kode baru dihabiskan saat langkah 2 berhasil. Bila di antara kedua langkah kode diganti teller, kedaluwarsa, atau saklar baru dinyalakan, langkah 2 dijawab `403 VERIFIKASI_DIPERLUKAN`.

**Langkah 2** — `POST /nasabah/aktivasi` (dalam sesi/cookie yang sama, atau dengan `aktivasi_token` untuk [aplikasi mobile](#aplikasi-mobile-bearer-token); maks. 15 menit setelah langkah 1)

```json
{
  "tempat_lahir": "Semarang", "tanggal_lahir": "2008-03-14", "jenis_kelamin": "P",
  "alamat_jalan": "Jl. Sidodadi Barat No. 8", "rt": "003", "rw": "005", "kelurahan": "Karangkidul",
  "kecamatan": "Semarang Tengah", "kota": "Kota Semarang", "kode_pos": "50136", "email": null,
  "wali_nama": "Slamet Riyadi", "wali_hubungan": "ayah", "wali_hp": "081298765432",
  "no_hp": "081311112222", "no_hp_confirmation": "081311112222",
  "password": "Ayu2026ok", "password_confirmation": "Ayu2026ok", "persetujuan": true
}
```

- Field data pribadi: lihat tabel [Profil](#profil).
- `no_hp`: dinormalisasi ke `08…`, harus `08` + 8–11 digit, **unik** ("No. HP sudah dipakai akun lain.").
- `no_hp_confirmation`: harus sama ("Konfirmasi No. HP tidak sama.").
- `password`: aturan sama dengan [Ganti password](#ganti-password) (tanpa password lama).
- `persetujuan`: wajib `true`.
- **Berhasil `201`:** `{ "message": "Aktivasi berhasil. Silakan masuk menggunakan No. HP dan password Anda.", "data": { "no_hp": "081311112222" } }`. **Tidak otomatis login.**
- **`403`:** `{ "message": "Sesi aktivasi tidak ditemukan atau sudah kedaluwarsa. …", "kode": "VERIFIKASI_DIPERLUKAN" }` → ulangi langkah 1.
- **`409 SUDAH_AKTIVASI`**, **`422`** validasi, **`429`** (10 per menit).

### Login

`POST /nasabah/login` dengan `{ "no_hp": "081234567890", "password": "Provita2026" }`.

- `no_hp` boleh `08…`, `62…`, atau `+62 …`. NIS/NISN/nomor rekening **tidak** diterima.
- **Berhasil:** `200 { "data": <Me> }`.
- **Gagal:** No. HP tidak terdaftar, password salah, akun/nasabah nonaktif, atau nasabah lembaga. Pesannya selalu sama:

```json
{ "message": "No. HP atau password salah.", "errors": { "no_hp": ["No. HP atau password salah."] }, "sisa_percobaan": 3 }
```

- **Batas percobaan:** 5 gagal per menit per No. HP + IP, **dan** 20 gagal per 60 menit per No. HP dari semua IP, dihitung bersama `POST /nasabah/token`. Setelah itu `429` dengan header `Retry-After: <detik>` dan body `{ "message": "...", "retry_after": 45 }`; `retry_after` bisa sampai 3600. Berlaku sama untuk No. HP yang tidak terdaftar. Login berhasil menghapus hitungan.

### Me

```json
{ "data": {
  "id": "uuid-nasabah", "nis": "25041", "nama": "Rizky Ramadhan", "nama_panggilan": "Rizky",
  "kelas": "XII TJKT 3", "jenis_nasabah": "siswa", "nomor_rekening": ["25041"],
  "no_hp": "081234567890", "login_terakhir": "2026-11-09T11:41:00+07:00"
} }
```

- `nis`: berisi nomor nasabah untuk guru/karyawan yang tidak punya NIS.
- `no_hp`: No. HP login.
- `login_terakhir`: login berhasil **sebelum** sesi ini, atau `null`.

### Ganti password

`PUT /nasabah/password` dengan `{ password_lama, password, password_confirmation }`. Aturan (`422` per field):

- **`password_lama`:** harus cocok, selain itu "Password saat ini salah.".
- **`password`:**
  - minimal 8 karakter;
  - mengandung huruf dan angka;
  - tidak sama dengan password lama;
  - tidak sama dengan NIS, NISN, nomor nasabah, nomor rekening, maupun No. HP ("Password tidak boleh sama dengan NIS/NISN, No. HP, atau nomor rekening.").
- **`password_confirmation`:** harus sama, selain itu "Konfirmasi password tidak sama.".

Berhasil: `200 { "message": "Password berhasil diganti." }`. **Sesi dan token di perangkat lain dikeluarkan** (`401`), sedangkan sesi/token ini tetap. Batas 10 permintaan per menit.

**Salah password saat ini** dihitung bersama untuk ganti password, ganti No. HP, dan hapus akun: 20 kali per 60 menit per akun → `429` dengan `{ message, retry_after }`. Hitungan ini terpisah dari login.

### Ganti No. HP

`PUT /nasabah/no-hp` dengan `{ password, no_hp, no_hp_confirmation }`.

- `password`: password saat ini ("Password saat ini salah.").
- `no_hp`: format sama dengan aktivasi, unik, dan berbeda dari nomor sekarang ("No. HP baru sama dengan No. HP sekarang.").
- Berhasil: `200 { "message": "No. HP berhasil diganti. Gunakan No. HP baru untuk masuk berikutnya.", "data": { "no_hp": "085700001111" } }`. Sesi tetap berjalan; No. HP di data pribadi ikut berubah. Batas 10 per menit.

### Hapus akun login

`POST /nasabah/akun/hapus` dengan `{ "password": "Provita2026" }`, lewat sesi web maupun Bearer token. Batas 10 per menit.

- **Password salah `422`:** `{ "message": "Password saat ini salah.", "errors": { "password": ["Password saat ini salah."] } }`. Akun tidak berubah.
- **Berhasil `200`:**

```json
{ "message": "Akun login Internet Banking Anda sudah dihapus. Rekening tabungan dan data transaksi Anda tetap tersimpan di bank. Anda bisa aktivasi lagi kapan saja." }
```

- **Dihapus:** akun login (No. HP login + password), riwayat login, dan semua token. Semua sesi web berakhir, termasuk sesi yang dipakai.
- **Tetap:** data nasabah (termasuk data pribadi), rekening, dan transaksi, karena merupakan pembukuan bank.
- Nasabah bisa [aktivasi](#aktivasi) lagi kapan saja, juga dengan No. HP yang sama. Saat kode aktivasi wajib, diperlukan kode baru, dan kalimat terakhir `message` menjadi "Untuk aktivasi lagi, minta kode aktivasi baru ke teller Bank Mini." Tampilkan `message` dari server, jangan teks tetap.

### Profil

`GET` mengembalikan field di bawah ditambah `no_hp` (No. HP login, hanya baca) dan `riwayat_login` (`[{ waktu, perangkat, ip }]`, maksimal 10).

`PUT` hanya menerima field berikut; `nama`, `nis`, `kelas`, `jenis`, dan `no_hp` diabaikan bila dikirim. Tabel yang sama berlaku untuk data pribadi di aktivasi langkah 2.

| Field | Aturan |
| --- | --- |
| `tempat_lahir`, `alamat_jalan`, `kelurahan`, `kecamatan`, `kota` | wajib, maks. 100–255 karakter |
| `tanggal_lahir` | wajib, `Y-m-d`, sebelum hari ini |
| `jenis_kelamin` | wajib, `L` / `P` |
| `rt`, `rw` | wajib, 1–3 digit |
| `kode_pos` | wajib, 5 digit |
| `email` | opsional, email |
| `wali_nama`, `wali_hubungan` (`ayah`/`ibu`/`wali`), `wali_hp` | wajib untuk siswa, opsional untuk lainnya |

Setelah berhasil:
- kolom `alamat` lama di tabel nasabah diisi gabungan alamat terstruktur;
- `nama_orang_tua` diisi dengan `wali_nama`.

### Rekening

```json
{ "data": [{
  "id": "uuid", "no_rekening": "25041", "produk": "reguler", "nama_produk": "Tabungan Pelajar", "utama": true,
  "saldo": "455286.00", "status": "aktif", "tanggal_buka": "2026-03-11", "suku_bunga": null,
  "jatuh_tempo": null, "jangka_bulan": null, "setoran_rutin": null
}], "meta": { "saldo_per": "2026-11-11T18:41:00+07:00" } }
```

- **`produk`:** dipetakan dari kode jenis rekening di `config/ib.php` (`produk`). Saat ini semua jenis berproduk `reguler`.
- **`utama`:** `true` untuk jenis rekening utama (kode `tabungan`).
- **`status`:** `aktif` atau `ditutup`. `jatuh_tempo` belum dipakai karena belum ada tabungan berjangka.
- **`suku_bunga`:** dari pengaturan *suku bunga tabungan per tahun* bila > 0, selain itu `null`.
- **Kepemilikan:** rekening yang tidak ada **atau** milik nasabah lain → `404` (bukan 403).

### Mutasi

Query:
- `dari`, `sampai` (`Y-m-d`; default 3 bulan terakhir s.d. hari ini);
- `jenis` (`masuk`/`keluar`);
- `kategori` (salah satu kategori di tabel bawah);
- `q` (maks. 100 karakter): cari di keterangan atau nomor referensi; `%` dan `_` dicari apa adanya;
- `page`;
- `per_page` (default 25, maks. 100).

Validasi tanggal (`422` di `dari`):
- "Rentang tanggal maksimal 3 bulan.";
- "Tanggal awal harus sebelum tanggal akhir.";
- "Format tanggal tidak valid.".

```json
{
  "data": [{
    "id": "uuid", "no_referensi": "0F3A9C21", "waktu": "2026-11-11T12:56:00+07:00",
    "jenis": "masuk", "kategori": "setoran_tunai", "keterangan": "Setoran tunai",
    "nominal": "200000.00", "saldo_setelah": "2562770.00", "petugas": "Dewi Lestari", "loket": null
  }],
  "meta": { "current_page": 1, "per_page": 25, "total": 23, "last_page": 1, "dari": "2026-08-11", "sampai": "2026-11-11" },
  "ringkasan": { "saldo_awal": "1842085.00", "total_masuk": "1396685.00", "total_keluar": "676000.00",
                 "saldo_akhir": "2562770.00", "jumlah_masuk": 12, "jumlah_keluar": 11 }
}
```

- Urutan terbaru dulu. Transaksi kas (tanpa rekening) tidak pernah ikut.
- **`kategori`:** dari jenis transaksi (`config/ib.php` → `kategori`):

  | Jenis transaksi | Kategori |
  | --- | --- |
  | setor | `setoran_tunai` |
  | tarik | `penarikan_tunai` |
  | biaya | `biaya_admin` |
  | autodebet | `pindah_buku` |
  | penutupan | `penutupan` |
  | koreksi | `koreksi` |
- **`petugas`:** `"Sistem"` untuk transaksi tanpa petugas (scheduler/console).
- **`ringkasan`:**
  - dihitung di database untuk seluruh periode, tidak terpengaruh `jenis`, `kategori`, `q`, maupun paginasi;
  - `saldo_awal` = saldo setelah transaksi terakhir sebelum `dari`, atau saldo awal rekening (termasuk saldo migrasi sistem lama).

### Transaksi terakhir

`GET /nasabah/mutasi/terakhir?limit=5` (default 5, maks. 20): transaksi terbaru dari semua rekening milik nasabah, tanpa batas periode. Tiap baris sama dengan mutasi ditambah `rekening_id`.

### PDF rekening koran

`GET /nasabah/rekening/{id}/mutasi.pdf?dari=&sampai=` mengikuti aturan tanggal yang sama, tanpa filter `jenis` dan tanpa paginasi.

- **Header:**
  - `Content-Type: application/pdf`;
  - `Content-Disposition: attachment; filename="rekening-koran-{nomor}-{dari}-{sampai}.pdf"`;
  - `Cache-Control: no-store`.
- **Batas:** 10 per menit.
- **Error:** tetap berformat JSON.

## Kode status

| Status | Arti |
| --- | --- |
| `400` | `DELETE /nasabah/token` dari sesi web |
| `401` | Belum login, sesi habis, token kedaluwarsa/dicabut, akun/nasabah dinonaktifkan, akun dihapus atau direset teller, atau password diganti dari perangkat lain → ke halaman Login |
| `403` `VERIFIKASI_DIPERLUKAN` | Aktivasi langkah 2 tanpa/lewat 15 menit dari langkah 1 → kembali ke langkah 1 |
| `404` | Data tidak ada / bukan milik nasabah |
| `409` `SUDAH_AKTIVASI` | Nasabah sudah punya akun → ke halaman Login |
| `419` | CSRF/sesi tidak tersedia atau kedaluwarsa: ambil ulang `csrf-cookie` |
| `422` | Validasi, format Laravel `{ message, errors: { field: [pesan] } }` |
| `429` | Rate limit, header `Retry-After` (detik) |

## Keamanan

- **Middleware:** `aktivasi/cek`, `aktivasi`, dan `login` melewati `ib.sesi` (wajib sesi, selain itu `419`; pengecualian hanya aktivasi mobile); `POST token` publik tanpa sesi; semua route `api/v1/nasabah/*` lain melewati `auth.nasabah` dan `throttle:ib` (60 per menit per akun). Ini dijaga oleh test *route inventory*.
- **Aktivasi:** pesan gagal sama untuk semua penyebab, dibatasi 5 per menit; respons cek hanya berisi nama/kelas. **Selama kode aktivasi belum wajib**, siapa pun yang tahu NISN **dan** nomor rekening bisa mengaktivasi akun yang belum aktif. Bila terlanjur diaktivasi orang lain, teller mereset akun.
- **Kode aktivasi:** disimpan sebagai HMAC-SHA256 dengan `APP_KEY` (kode tetap berlaku setelah rotasi kunci bila kunci lama ada di `APP_PREVIOUS_KEYS`). Kode asli hanya ada di respons penerbitan (`no-store`), tidak di log, sesi, maupun props Inertia. Slip memuat NISN, jadi slip yang hilang harus segera diganti kodenya.
- **Batas per akun:** tidak bergantung pada IP, sehingga tetap berlaku bila penyerang berganti IP. Konsekuensinya, orang yang tahu No. HP nasabah bisa sengaja mengunci **login baru** nasabah itu sampai 60 menit; sesi dan token yang sudah ada tidak terganggu. Jendela aktivasi sengaja dibuat pendek (5 menit) karena kodenya tidak mungkin ditebak dalam jatah itu. Memperkecil menit memperpendek kunci tetapi menambah jatah tebakan.
- **Lama respons login** dibuat sama untuk No. HP terdaftar, tidak terdaftar, dan akun nonaktif.
- **IP klien** bergantung pada `TRUSTED_PROXIES`, lihat README.
- **CSRF:** aktivasi tanpa sesi tidak membaca cookie apa pun dan hasilnya hanya ada di body respons, jadi situs lain tidak bisa menumpang sesi nasabah. Permintaan dari origin frontend tetap wajib token CSRF, termasuk bila membawa Bearer token.
- **Token:** disimpan sebagai hash SHA-256 di `personal_access_tokens` dengan ability `nasabah`; pemiliknya diperiksa setiap permintaan. Batas `ib*` dihitung per akun, sama untuk sesi dan token.
- **Header respons API:** `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, dan HSTS bila HTTPS.
- **Activity log `nasabah`:** aktivasi, login, logout, ganti password, ganti No. HP, simpan profil, hapus akun oleh nasabah (`hapus_akun`), reset akun oleh petugas, penerbitan dan pemakaian kode aktivasi, dan unduh PDF. Password dan kode tidak pernah dicatat.
- **Data pribadi:** API hanya mengumpulkan data di tabel Profil. NIK maupun foto dokumen tidak diminta.

## Akun nasabah

- **Aktivasi oleh nasabah sendiri;** teller tidak membuat akun maupun password. Halaman detail nasabah di panel menampilkan status IB: *Belum aktivasi* (dengan identitas yang dipakai aktivasi: NISN atau No. nasabah) atau *Aktif* (No. HP login, tanggal aktivasi, login terakhir).
- **Reset akun IB** (permission `nasabah.reset_password_ib`, teller & bendahara) untuk nasabah yang lupa password atau ganti nomor: akun dihapus, semua sesi dan tokennya langsung berakhir, lalu nasabah aktivasi ulang dan membuat No. HP & password baru.
- **Kode aktivasi** (permission `nasabah.kode_aktivasi`, teller & bendahara): diterbitkan dari detail nasabah, atau per kelas di **Nasabah → Kode aktivasi** (maks. 500 slip per PDF). Hanya untuk nasabah aktif tanpa akun IB. Satu nasabah satu kode: kode baru menghanguskan yang lama. Kode hanya tampil sekali.
- **Hapus akun oleh nasabah:** [lewat aplikasi](#hapus-akun-login) dengan password. Status di panel kembali *Belum aktivasi*. Aktivitas akun yang sudah dihapus tetap ada di Log aktivitas, tetapi kolom Pengguna tertulis *Sistem*; nasabahnya terlihat dari `nasabah` dan `no_hp` di rincian entri `hapus_akun`.
- **Token kedaluwarsa:** `php artisan sanctum:prune-expired --hours=24` dijadwalkan setiap hari 03:30.
- **Riwayat login:** `php artisan ib:bersihkan-login` menyimpan 50 entri terakhir per akun. Dijadwalkan setiap Minggu 03:00.

## Menjalankan bersama `provita-ib` secara lokal

1. **Laravel** (`.env`):
   - `SANCTUM_STATEFUL_DOMAINS=localhost:5173`
   - `IB_URL=http://localhost:5173`
   - `IB_SESSION_DOMAIN=` (kosong)
   - `SESSION_SECURE_COOKIE=false`
   
   Lalu `php artisan migrate --seed` dan `php artisan serve` (port 8000). Dengan `APP_ENV=local`, seeder membuat 3 nasabah contoh:
   - **belum aktivasi:** NISN `0090025039` + rekening `25039` (untuk mencoba alur aktivasi);
   - **aktif:** login `081234567891` / `Provita2026`;
   - **aktif, data lengkap:** login `081234567890` / `Provita2026`.
2. **Frontend** (`provita-ib`): `VITE_USE_MOCK=false VITE_API_URL=http://localhost:8000 npm run dev`.
