# Panduan Instalasi Pluto Edukasi di cPanel (rucisoft.id)

**PLUTO** = **P**erangkat **LU**nak **T**utorial **O**nline

Pluto Edukasi (sebelumnya bernama **Pluto Hub**) adalah situs dan pusat pengelolaan ekosistem Pluto untuk PT SEN. Isinya:

- **situs publik dengan CMS**: halaman produk Pluto Studio, Pluto Kelas, Pluto Marketplace, Pluto Bimbel, dan format .pluto, berita, **laporan kegiatan workshop dengan galeri foto**, halaman informasi, serta formulir kontak;
- data induk sekolah dan guru, serta peta sekolah (GIS);
- program dan workshop: pendaftaran, jadwal JP, kamar peserta lewat Event Organizer, presensi QR dan sertifikat;
- aktivitas Pluto Studio, Pluto Player dan IFP (telemetri);
- paket layanan, kontrak dan seat, invoice dan pembayaran;
- alert, tugas tindak lanjut, tiket dukungan dan laporan;
- **Portal Pemerintah** untuk Dinas dan kepala daerah, dengan cakupan data sesuai penugasan.

| Bagian | Alamat | Dipakai oleh |
|---|---|---|
| Situs publik | `https://edukasi.rucisoft.id` | Siapa saja: beranda, halaman produk, berita, kontak, pendaftaran workshop lewat tautan, presensi QR |
| **Portal internal** | `https://edukasi.rucisoft.id/app` | Tim PT SEN (admin, program, keuangan, dukungan, konten, analis), guru, Event Organizer |
| **Portal Pemerintah** | `https://edukasi.rucisoft.id/pemerintah` | Gubernur, Dinas Provinsi, Bupati/Wali Kota, Dinas Kab/Kota, pengawas, kepala sekolah |
| Verifikasi sertifikat | `https://edukasi.rucisoft.id/verifikasi` | Publik (memindai QR pada sertifikat) |
| API integrasi | `https://edukasi.rucisoft.id/api/v1/...` | Pluto Studio, Player, Kelas, Marketplace, IFP, payment gateway |

Folder `vendor/` (PHP) dan `public/build/` (Vue + TypeScript yang sudah dikompilasi) sudah disertakan. **Server tidak perlu Node.js, npm, maupun Composer.**

Contoh di panduan ini memakai alamat `edukasi.rucisoft.id`. Ganti bila Anda memakai alamat lain.

> **Tentang nama lama.** Pengenal teknis tetap memakai nama lama agar rancangan integrasi (SSO dan API) tidak berubah: endpoint `/api/v1/...`, awalan token `hub_`/`pms_`/`pmd_`, variabel `.env` berawalan `HUB_`, dan perintah `php artisan hub:...`. Yang berubah hanya nama tampilan, alamat situs, nama folder, dan awalan nomor sertifikat baru (`PE/...`).

---

## 1. Kebutuhan server

| Kebutuhan | Keterangan |
|---|---|
| PHP | **8.3 atau lebih baru** (cPanel › *MultiPHP Manager* / *Select PHP Version*) |
| Ekstensi PHP | `pdo_mysql`, `mbstring`, `openssl`, `tokenizer`, `xml`, `ctype`, `fileinfo`, **`gd`** (QR & PDF), `zip`, `curl`, `dom`, `zlib` |
| Database | MySQL 8 atau **MariaDB 10.6+** (diuji di MariaDB 10.11) |
| HTTPS | **Wajib** (cookie sesi dikirim dengan atribut *secure*) |
| Akses | Terminal cPanel (atau SSH) dan **Cron Jobs** |

Cek di Terminal cPanel:

```bash
php -v
php -m | grep -i -E "gd|pdo_mysql|zip|zlib"
```

Bila yang muncul bukan 8.3, gunakan jalur PHP lengkap, misalnya `/opt/cpanel/ea-php83/root/usr/bin/php`, dan ganti `php` di semua perintah di bawah dengan jalur itu (termasuk di cron).

---

## 2. Buat subdomain

1. cPanel › **Domains** › **Create A New Domain**.
2. Domain: `edukasi.rucisoft.id`.
3. **Document Root**: `pluto-edukasi/public` (hapus centang *Share document root* bila ada).
4. Simpan, lalu aktifkan HTTPS di cPanel › **SSL/TLS Status** › *Run AutoSSL*.

> Document root **harus** folder `public`. Bila hosting memaksa document root ke folder `pluto-edukasi`, berkas `.htaccess` di folder itu sudah meneruskan semua permintaan ke `public/` dan menutup akses ke `.env`, `storage`, `vendor`, dan folder lain. Cara ini hanya cadangan.

---

## 3. Unggah dan ekstrak

1. cPanel › **File Manager** › folder home (`/home/AKUNCPANEL`).
2. Unggah `pluto-edukasi-v1.3.zip` (±27 MB).
3. Di **Terminal** cPanel:

```bash
cd ~
unzip -q pluto-edukasi-v1.3.zip
ls pluto-edukasi
```

Hasilnya folder `~/pluto-edukasi` berisi `app`, `public`, `vendor`, dan lainnya.

---

## 4. Buat database

1. cPanel › **MySQL® Database Wizard**.
2. Nama database, misalnya `plutoedukasi` (menjadi `AKUNCPANEL_plutoedukasi`).
3. Buat user database, misalnya `plutoedukasi`, dengan kata sandi kuat. Catat kata sandinya.
4. Beri user itu **ALL PRIVILEGES** pada database tadi.

---

## 5. Atur `.env`

```bash
cd ~/pluto-edukasi
cp .env.example .env
nano .env
```

Ubah minimal baris berikut:

```ini
APP_URL=https://edukasi.rucisoft.id

DB_DATABASE=AKUNCPANEL_plutoedukasi
DB_USERNAME=AKUNCPANEL_plutoedukasi
DB_PASSWORD=kata-sandi-database

# Alamat aplikasi Pluto lain (tautan dan integrasi)
PLUTO_STUDIO_URL=https://studio.rucisoft.id
PLUTO_PLAYER_URL=https://studio.rucisoft.id/player
PLUTO_KELAS_URL=https://kelas.rucisoft.id
PLUTO_MARKETPLACE_URL=https://market.rucisoft.id
PLUTO_BIMBEL_URL=https://bimbel.rucisoft.id
```

Simpan dengan `Ctrl+O`, `Enter`, lalu `Ctrl+X`. Buat kunci aplikasi:

```bash
php artisan key:generate --force
```

Pengaturan lain (boleh dibiarkan bawaan):

| Variabel | Bawaan | Arti |
|---|---|---|
| `GOOGLE_MAPS_BROWSER_KEY` | kosong | Kunci Google Maps JavaScript API untuk peta. **Kosong = peta memakai OpenStreetMap** (lihat langkah 14) |
| `GOOGLE_MAPS_SERVER_KEY` | kosong | Kunci Geocoding API untuk mencari titik sekolah dari alamat |
| `HUB_GEOCODE_DAILY_LIMIT` | `500` | Batas permintaan geocoding per hari (menjaga biaya Google) |
| `HUB_CLOCK_SKEW_MINUTES` | `10` | Selisih jam perangkat dan server yang ditandai mencurigakan |
| `HUB_LATE_EVENT_HOURS` | `24` | Event yang datang lebih lambat dari ini ditandai "terlambat" dan memicu hitung ulang statistik |
| `HUB_OFFLINE_TOKEN_DAYS` | `14` | Masa berlaku token perangkat (Player/IFP) untuk kerja offline |
| `HUB_OFFLINE_GRACE_DAYS` | `7` | Masa tenggang setelah seat/kontrak berakhir |
| `HUB_ATTENDANCE_QR_MINUTES` | `30` | Masa berlaku QR presensi workshop |
| `HUB_TAX_RATE` | `0` | Tarif PPN (%) bawaan untuk baris invoice baru; Keuangan tetap memeriksa |
| `HUB_INVOICE_DUE_DAYS` | `30` | Jatuh tempo invoice (hari) |
| `HUB_PAYMENT_WEBHOOK_SECRET` | kosong | Rahasia HMAC webhook payment gateway. Isi string acak panjang bila gateway diaktifkan |
| `PLUTO_DEMO_LOGIN` | `true` | Panel "Coba sebagai…" di halaman masuk |
| `HUB_DEMO_MFA_HINT` | `true` | Menampilkan kode MFA akun demo di layar MFA |
| `HUB_DEMO_SEED` | `true` | Mengisi data contoh saat `migrate --seed` |

> **Penting:** sebelum dipakai dengan data asli, ubah `PLUTO_DEMO_LOGIN`, `HUB_DEMO_MFA_HINT`, dan `HUB_DEMO_SEED` menjadi `false` (langkah 16).

---

## 6. Izin folder

```bash
cd ~/pluto-edukasi
chmod -R 775 storage bootstrap/cache
```

---

## 7. Buat tabel dan data

### Pilihan A: dengan data contoh (dianjurkan untuk uji coba)

```bash
cd ~/pluto-edukasi
php artisan migrate --seed --force
```

Proses ini sekitar 1–2 menit. Data contoh adalah **pilot Kabupaten Bandung**:

- 45 wilayah (Provinsi Jawa Barat, Kab. Bandung dengan **31 kecamatan**, beberapa kab/kota lain) dan 139 sekolah, sebagian sudah berkoordinat dan sebagian menunggu verifikasi lokasi.
- Program **Pelatihan Guru Pluto Kabupaten Bandung 2026/2027** dengan 31 workshop (satu per kecamatan), peserta, jadwal JP, kamar EO, presensi, survei, dan sertifikat.
- Aktivitas Pluto Studio/Player/IFP selama beberapa bulan, termasuk dead letter dan sinkron terlambat.
- Paket layanan, kontrak dan seat, invoice (lunas, sebagian, jatuh tempo), pembayaran menunggu verifikasi.
- Alert, tugas tindak lanjut, tiket dukungan, perjanjian berbagi data dengan Pemprov dan Pemkab.
- Akun pejabat dengan cakupan berbeda dan **satu akun pejabat yang sudah dicabut**.

### Pilihan B: instalasi bersih (tanpa data contoh)

Ubah dulu di `.env`: `HUB_DEMO_SEED=false`, `PLUTO_DEMO_LOGIN=false`, `HUB_DEMO_MFA_HINT=false`. Lalu:

```bash
cd ~/pluto-edukasi
php artisan migrate --force
php artisan hub:admin admin@rucisoft.id "Admin Pluto Edukasi"
```

Perintah terakhir mengisi definisi KPI, paket layanan awal, organisasi PT SEN, dan isi awal situs (halaman lima produk), lalu meminta kata sandi admin (minimal 10 karakter). MFA (aplikasi authenticator) diatur saat masuk pertama. Setelah itu buat pengguna internal di **Administrasi › Pengguna internal**, impor sekolah lewat **Sekolah › Impor**, dan tambahkan pejabat di **Pejabat & scope**.

---

## 8. Optimasi produksi

```bash
cd ~/pluto-edukasi
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

Jalankan ulang tiga perintah `*:cache` setiap kali `.env` diubah.

---

## 9. Cron (wajib)

cPanel › **Cron Jobs** › tambahkan, setiap menit (`* * * * *`):

```bash
cd ~/pluto-edukasi && php artisan schedule:run >> /dev/null 2>&1
```

Cron ini menjalankan:

| Jadwal | Tugas |
|---|---|
| Setiap menit | Antrean pekerjaan: pembuatan laporan PDF/CSV, ekspor, hitung ulang statistik |
| Setiap 15 menit | Evaluasi aturan alert (satu alert per periode) |
| Harian 00:15 WIB | Seat/kontrak yang habis masa berlaku, invoice lewat jatuh tempo |
| Harian 01:30 WIB | **Cadangan database otomatis** (`hub:backup`, disimpan 14 hari) |
| Harian | Pengosongan alamat IP sesi yang berumur lebih dari 90 hari |

> Tanpa cron, laporan akan tetap berstatus "antre" dan alert tidak muncul.

---

## 10. Batas ukuran unggahan

Bukti transfer, lampiran tiket, dan berkas impor sekolah/guru diunggah lewat portal. Berkas `public/.user.ini` sudah berisi nilai yang dianjurkan. Bila tidak berpengaruh, di cPanel › **MultiPHP INI Editor** pilih domain `edukasi.rucisoft.id` lalu atur `upload_max_filesize` 64M, `post_max_size` 70M, `memory_limit` 512M, `max_execution_time` 300.

---

## 11. Uji coba

Buka `https://edukasi.rucisoft.id`, tekan **Masuk**. Panel **Coba sebagai…** mengisi email dan kata sandi otomatis. Semua akun memakai MFA; dalam mode demo kode MFA ditampilkan di layar.

### Akun contoh (Pilihan A)

Semua akun memakai kata sandi **`PlutoDemo2026`**.

Data demo mencakup tiga wilayah: **Kabupaten Bandung** (Jawa Barat), **Kota Administrasi Jakarta Utara** (DKI Jakarta), dan **Provinsi Bengkulu**. Daftar lengkap akun per wilayah, termasuk contoh guru di setiap tahap workshop, ada di berkas **`DAFTAR-AKUN-DEMO.md`**. Tabel di bawah ini contoh utamanya.

**Tim PT SEN** (portal `/app`):

| Peran | Email | Yang bisa dicoba |
|---|---|---|
| Superadmin | `admin@pluto-demo.id` | Semua menu, pengguna, pejabat & scope, perjanjian data, integrasi & token API, pengaturan, jejak audit |
| Program | `program@pluto-demo.id` | Program, workshop, jadwal JP, peserta, antrean verifikasi, kamar EO, presensi QR, sertifikat |
| Keuangan | `keuangan@pluto-demo.id` | Paket, kontrak & seat, invoice, nota kredit, pembayaran, verifikasi & alokasi |
| Dukungan | `dukungan@pluto-demo.id` | Tiket dukungan, alert, tugas tindak lanjut, pesan masuk dari situs |
| Analis | `analis@pluto-demo.id` | Aktivitas & sinkron, perangkat, materi, peta, laporan |
| Konten & situs | `konten@pluto-demo.id` | **CMS**: halaman produk, berita, halaman informasi, pustaka gambar, pesan masuk, teks beranda |

**Pemerintah** (portal `/pemerintah`):

| Peran | Email | Cakupan |
|---|---|---|
| Gubernur | `gubernur@jabarprov.pluto-demo.id` | Agregat Provinsi Jawa Barat saja (tanpa nama guru) |
| Kadisdik Provinsi | `kadisdik@jabarprov.pluto-demo.id` | Agregat & detail provinsi |
| Bupati Bandung | `bupati@bandungkab.pluto-demo.id` | Agregat Kab. Bandung |
| Disdik Kab. Bandung | `disdik@bandungkab.pluto-demo.id` | Detail, tindak lanjut, ekspor Kab. Bandung |
| Pengawas Soreang | `pengawas.soreang@bandungkab.pluto-demo.id` | Kecamatan Soreang |
| Kepala sekolah | `kepsek.soreang1@bandungkab.pluto-demo.id` | Sekolahnya sendiri |
| Mantan Kabid | `mantan.kabid@bandungkab.pluto-demo.id` | **Penugasan sudah dicabut**: akses data dan tokennya ditolak |
| Kasudin Pendidikan Jakarta Utara | `kasudin@jakut.pluto-demo.id` | Detail, tindak lanjut, ekspor Jakarta Utara |
| Gubernur Bengkulu | `gubernur@bengkuluprov.pluto-demo.id` | Agregat seluruh Provinsi Bengkulu |
| Kadis Dikbud Provinsi Bengkulu | `kadisdik@bengkuluprov.pluto-demo.id` | Detail SMA/SMK, tindak lanjut, ekspor provinsi |

**Event Organizer** (portal `/app`): `operasional@eo.pluto-demo.id` (EO Pasundan Kreasi), `nadia@eo.pluto-demo.id` (EO Mitra Acara). EO hanya melihat workshop yang ditugaskan ke perusahaannya, daftar peserta untuk keperluan kamar, dan pembagian kamar (rooming) yang bisa diekspor.

**Guru** (portal `/app`): `rina.kartika@sdnharapan.sch.id`, `andi.saputra@smpcahaya.sch.id`. Guru melihat workshop yang diikuti, sertifikat (unduh PDF), seat dan materi miliknya, serta tiket bantuan.

### Alur yang dianjurkan

1. **Program** › **Workshop** › buka workshop Soreang: lihat jadwal JP, peserta, kamar, lalu tab Presensi › tampilkan **QR presensi**. Pindai dengan ponsel sebagai guru. QR yang sudah kedaluwarsa ditolak.
2. **Program** › **Antrean verifikasi**: setujui pendaftar baru. Bila kuota penuh, pendaftar masuk daftar tunggu bernomor.
3. **EO Rizal** › **Workshop ditangani** › **Kamar**: bagi kamar twin, ekspor CSV.
4. **Keuangan** › **Kontrak & seat** › buat kontrak 50 seat × 12 bulan × Rp100.000 = **Rp60.000.000**, buat invoice, lalu di **Pembayaran** catat pembayaran sebagian dan verifikasi.
5. **Analis** › **Peta sekolah** › tab **Belum terpetakan**: geocode alamat, atau tetapkan titik dengan klik peta. Setiap perubahan titik tercatat.
6. **Disdik Bandung** › Portal Pemerintah › **Peta** dan **Sekolah**: coba buka sekolah di kabupaten lain lewat URL; aksesnya ditolak dan tercatat di audit.
7. **Gubernur** › Portal Pemerintah: hanya angka agregat, menu Guru tidak muncul.
8. **Dukungan** › **Alert** › validasi alert lalu **buat tugas**, pantau di papan **Tugas tindak lanjut**.
9. Buka `https://edukasi.rucisoft.id/verifikasi` dan masukkan kode dari sertifikat Rina.
10. **Konten** › **Situs & CMS** › **Halaman produk** › buka Pluto Kelas, ubah tagline, lalu **Simpan**. Lihat hasilnya di `/produk/pluto-kelas`. Buka **Riwayat revisi** untuk memulihkan versi sebelumnya.
11. Isi formulir di `/kontak` sebagai pengunjung, lalu lihat pesannya di **Konten** › **Pesan masuk**.
12. Buka `/kegiatan` sebagai pengunjung: 15 laporan workshop dari Bandung, Jakarta Utara, dan Bengkulu, masing-masing 6–8 foto berketerangan. Klik foto untuk memperbesar, geser dengan panah atau usap di ponsel.
13. **Konten** › **Laporan workshop**: di kotak **Workshop selesai yang belum punya laporan** tekan **Tulis laporan** pada KBB26-08. Judul, ringkasan, dan isi terisi dari data workshop. Seret beberapa foto ke kotak **Galeri foto**, isi keterangannya, pilih **Jadikan sampul**, lalu **Terbitkan**.

---

## 12. Mengelola situs (CMS)

Isi situs publik dikelola dari portal internal, menu **Situs & CMS**. Peran yang bisa memakainya:

| Peran | Hak |
|---|---|
| Konten & situs | Mengubah dan menerbitkan semua isi situs, mengelola gambar, menangani pesan masuk |
| Dukungan | Melihat isi situs dan menangani pesan masuk |
| Superadmin | Semua |

Buat akun peran **Konten & situs** di **Administrasi › Pengguna internal**.

| Menu | Isi |
|---|---|
| Ringkasan situs | Jumlah halaman terbit/draf, pesan baru, serta teks beranda, bagian pemerintah daerah, email, telepon, WhatsApp, dan alamat |
| Halaman produk | Lima produk awal (Studio, Kelas, Marketplace, Bimbel, Pluto Media .pluto). Tiap produk: tagline, ringkasan, warna, ikon, alamat aplikasi, untuk siapa, daftar fitur, isi bebas, galeri, pertanyaan umum, dan teks untuk mesin pencari. Urutan bisa diubah dengan tombol ▲▼ |
| Berita | Kabar dan pengumuman, bisa dikaitkan ke produk, **dijadwalkan** terbit, dan diberi **galeri foto** berketerangan |
| Laporan workshop | Berita yang dikaitkan ke satu workshop: ringkasan, capaian, dan foto kegiatan. Tampil di halaman publik **`/kegiatan`**, di beranda, dan di daftar berita |
| Halaman informasi | Halaman tetap seperti Tentang dan Kebijakan privasi; centang **Tampil di kaki situs** agar muncul di menu |
| Pustaka gambar | Unggah JPG, PNG, WebP, atau GIF (maks. 8 MB). Gambar lebar diperkecil ke 2.400 px, data EXIF/lokasi dibuang. Gambar yang masih dipakai tidak bisa dihapus |
| Pesan masuk | Pesan dari formulir `/kontak`, dengan status baru, diproses, selesai, atau spam |

Cara kerja penting:

- **Draf dan terbit.** Isi baru selalu draf. Draf hanya bisa dilihat staf CMS yang sedang masuk (tampil dengan pita "Pratinjau draf"); pengunjung mendapat halaman tidak ditemukan.
- **Penulisan.** Isi ditulis dengan Markdown lewat bilah alat (tebal, judul, daftar, tautan, tabel, gambar) dan tab **Pratinjau**. HTML mentah dan tautan `javascript:` dibuang otomatis.
- **Riwayat revisi.** Setiap simpan menyimpan revisi (30 terakhir). **Pulihkan** mengembalikan isi tanpa mengubah status terbit.
- **Jejak audit.** Terbit, tarik, ubah, hapus, dan unggah gambar tercatat di **Jejak audit**.
- **Formulir kontak.** Dilindungi pembatas laju (5 kiriman per 10 menit per alamat IP) dan kolom jebakan bot. Pengguna berperan Konten & situs dan Dukungan menerima notifikasi di kotak masuk portal.
- **Mesin pencari.** `/sitemap.xml` dan `/robots.txt` dibuat otomatis dari halaman yang terbit.

### Laporan workshop dan galeri foto

Setelah workshop selesai, tim konten menulis laporan hasil pelaksanaan beserta foto-fotonya:

1. Buka **Situs & CMS** › **Laporan workshop**. Kotak di atas menampilkan workshop berstatus *Selesai* atau *Dievaluasi* yang belum punya laporan. Tekan **Tulis laporan**. Bisa juga dari **Workshop** › buka workshop › tab **Ringkasan** › **Tulis laporan & unggah foto**.
2. Judul, alamat, ringkasan, dan kerangka isi (ringkasan kegiatan, rangkaian sesi, hasil dan capaian, cerita peserta, tindak lanjut) terisi otomatis dari data workshop. Lengkapi bagian yang masih bertanda kurung.
3. Di kotak **Galeri foto**, seret banyak foto sekaligus dari komputer, atau tekan **Unggah foto** lalu pilih beberapa berkas (Ctrl/Cmd + klik). Foto diunggah satu per satu dengan penghitung kemajuan, sehingga batas unggahan server cukup 8 MB per foto. **Dari pustaka** memilih beberapa gambar yang sudah ada.
4. Isi **keterangan** tiap foto, atur urutan dengan ◀ ▶, dan tekan **Jadikan sampul** pada foto yang akan tampil di kartu laporan. Maksimal 60 foto per tulisan.
5. **Simpan** untuk draf, atau **Terbitkan**. Isi tanggal mendatang di **Tanggal terbit** untuk menjadwalkan.

Di situs, laporan menampilkan kotak keterangan kegiatan (tanggal, tempat, wilayah, program, pelaksana) dan angka capaian yang dihitung langsung dari data workshop: guru hadir, jumlah sekolah, JP, sertifikat terbit, dan rata-rata kepuasan survei. Angkanya agregat, tanpa nama peserta. Hilangkan centang **Tampilkan angka capaian di situs** bila tidak ingin menampilkannya. Halaman `/kegiatan` bisa disaring per kabupaten/kota.

Galeri foto juga tersedia untuk **berita umum** (tanpa kaitan workshop). Foto galeri memakai pustaka gambar yang sama: diperkecil ke 2.400 px dan data EXIF/lokasi dibuang. Foto yang masih ada di galeri tidak bisa dihapus dari pustaka; keluarkan dulu dari galeri.

> **Izin foto.** Pastikan peserta yang tampil di foto sudah setuju fotonya dipublikasikan, terutama foto anak didik. Hindari foto yang memperlihatkan data pribadi (daftar hadir, layar berisi nama dan nilai).

> Halaman **Kebijakan privasi** disiapkan sebagai **draf**. Tinjau bersama penasihat hukum sebelum diterbitkan.

---

## 13. Peran Event Organizer

EO adalah mitra penyelenggara acara (pengganti peran "hotel" di SRS). Admin membuat organisasi bertipe **EO** di **Organisasi**, lalu akun EO di **Pengguna internal** dengan peran *EO*. Tim Program menetapkan EO pada tiap workshop. EO tidak melihat data keuangan, nilai, atau aktivitas guru.

---

## 14. Peta: Google Maps atau OpenStreetMap

Tanpa kunci, peta memakai **OpenStreetMap** (gratis, tanpa pengaturan). Untuk Google Maps:

1. Google Cloud Console › buat proyek › aktifkan **Maps JavaScript API** dan **Geocoding API**, aktifkan penagihan.
2. Buat dua kunci API:
   - Kunci browser: batasi ke *HTTP referrer* `https://edukasi.rucisoft.id/*`, API = Maps JavaScript API.
   - Kunci server: batasi ke *alamat IP* server cPanel, API = Geocoding API.
3. Isi `GOOGLE_MAPS_BROWSER_KEY` dan `GOOGLE_MAPS_SERVER_KEY` di `.env`, lalu `php artisan config:cache`.

Geocoding tidak pernah menebak lokasi: alamat yang ambigu masuk antrean **Belum terpetakan** untuk diverifikasi manusia.

---

## 15. Integrasi dan API

- Dokumentasi API: `https://edukasi.rucisoft.id/openapi.yaml` (OpenAPI 3; buka di Swagger Editor).
- Token layanan (`pms_…`) untuk Pluto Studio, Player, Kelas, Marketplace dibuat di **Administrasi › Integrasi**. Token hanya ditampilkan sekali.
- Endpoint utama: `POST /api/v1/events/batch` (telemetri, idempoten per `event_id`), `POST /api/v1/player/sync` (token perangkat `pmd_…`), `GET /api/v1/schools`, `GET /api/v1/memberships/me`, endpoint `government/*` untuk pejabat.
- Webhook pembayaran: `POST /api/v1/webhooks/payments/{provider}` dengan tanda tangan HMAC-SHA256 memakai `HUB_PAYMENT_WEBHOOK_SECRET`. Webhook yang sama dikirim ulang tidak tercatat dua kali.
- Pengguna juga dapat membuat token pribadi (`hub_…`) di **Akun & keamanan**.

> Data contoh memakai token layanan demo `pms_demo_<sumber>_2026`. **Cabut semua token demo** di menu Integrasi sebelum produksi.

---

## 16. Matikan mode demo setelah uji coba

Di `.env` ubah:

```ini
PLUTO_DEMO_LOGIN=false
HUB_DEMO_MFA_HINT=false
HUB_DEMO_SEED=false
```

lalu `php artisan config:cache`. Ganti kata sandi akun contoh yang tetap dipakai, cabut token demo, atau mulai ulang dengan Pilihan B.

---

## 17. Cadangan dan pemulihan

| Yang dicadangkan | Cara |
|---|---|
| Database (otomatis) | Cron membuat `storage/app/backups/pluto-edukasi-YYYYmmdd-HHMMSS.jsonl.gz` setiap hari pukul 01:30, disimpan 14 hari |
| Database (manual) | `php artisan hub:backup` atau cPanel › **Backup** › *Download a MySQL Database Backup* |
| Berkas unggahan | folder `~/pluto-edukasi/storage/app` |
| Konfigurasi | `~/pluto-edukasi/.env` (simpan di tempat aman, berisi `APP_KEY`) |

Unduh berkas cadangan secara berkala ke luar server. Memulihkan (menimpa seluruh isi database):

```bash
cd ~/pluto-edukasi
php artisan down
php artisan hub:restore storage/app/backups/pluto-edukasi-20261215-013000.jsonl.gz --force
php artisan up
```

---

## 18. Memperbarui instalasi yang sudah ada

Data tetap aman. Zip tidak berisi `.env` dan isi `storage/`.

```bash
cd ~/pluto-edukasi && php artisan hub:backup
cd ~
unzip -oq pluto-edukasi-vX.Y.zip -d ~/hub-baru
cd ~/pluto-edukasi
php artisan down
cp -a ~/hub-baru/pluto-edukasi/. ~/pluto-edukasi/
php artisan migrate --force
php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan up
rm -rf ~/hub-baru
```

### Ke Pluto Edukasi v1.3: tema dan logo seragam

Ikuti langkah pembaruan di atas dengan `pluto-edukasi-v1.3.zip`. Versi ini menyeragamkan tampilan dengan seluruh ekosistem Pluto Edukasi: logo P putih di kotak gradasi biru dengan titik emas, warna navy `#0A3F7A`, biru `#0A6CC2`, biru muda `#009DDC`, dan emas `#FDB913`. Logo di header, favicon, dan ikon aplikasi (192/512 px) memakai berkas `public/pluto-icon.svg` yang sama di kelima aplikasi. Data dan pengaturan tidak berubah. `php artisan migrate --force` hanya menyesuaikan warna kartu produk Studio dan Kelas di CMS bila masih memakai warna bawaan lama.

Setelah memperbarui, jalankan `php artisan view:cache`. Bila browser masih menampilkan logo atau warna lama, muat ulang paksa (Ctrl+F5).


### Dari Pluto Edukasi v1.1 ke v1.2

Ikuti langkah di atas dengan zip terbaru (`pluto-edukasi-v1.3.zip` sudah berisi semua perubahan v1.2). `php artisan migrate --force` menambah kolom galeri dan kaitan workshop pada tabel berita; isi lama tidak berubah. Bila instalasi memakai data demo, tambahkan contoh laporan kegiatan dan foto tanpa menghapus data lain:

```bash
php artisan db:seed --class=LaporanWorkshopDemoSeeder --force
```

Perintah ini aman diulang (contoh yang sudah ada dilewati). Lalu kosongkan cache tampilan: `php artisan view:cache`.

### Dari Pluto Hub v1.0 (hub.rucisoft.id)

Bila Pluto Hub v1.0 sudah terpasang, data tetap dipakai:

1. Cadangkan: `cd ~/pluto-hub && php artisan hub:backup`.
2. Ekstrak zip ini lalu salin isinya ke folder lama: `cp -a ~/hub-baru/pluto-edukasi/. ~/pluto-hub/` (atau ganti nama folder `pluto-hub` menjadi `pluto-edukasi` dan sesuaikan document root).
3. Buat subdomain `edukasi.rucisoft.id` dengan document root ke folder tadi, aktifkan AutoSSL.
4. Di `.env` ubah `APP_NAME="Pluto Edukasi"`, `APP_URL=https://edukasi.rucisoft.id`, tambahkan `PLUTO_BIMBEL_URL=https://bimbel.rucisoft.id`.
5. `php artisan migrate --force`, lalu `php artisan db:seed --class=CmsSeeder --force` untuk mengisi halaman lima produk (tidak menimpa isi yang sudah ada).
6. `php artisan config:cache && php artisan route:cache && php artisan view:cache`.
7. Arahkan `hub.rucisoft.id` ke alamat baru: cPanel › **Domains** › **Redirects**, *Permanent (301)*, dari `hub.rucisoft.id` ke `https://edukasi.rucisoft.id`, pilih *Wild Card Redirect*. Tautan sertifikat lama (`/verifikasi/...`) tetap berfungsi lewat pengalihan ini.

Sertifikat lama tetap bernomor `HUB/...`; sertifikat baru bernomor `PE/...`. Berkas cadangan lama (`hub-*.jsonl.gz`) tetap bisa dipulihkan.

Untuk **mengulang data contoh dari awal** (semua data dihapus): `php artisan migrate:fresh --seed --force`.

---

## Mengatasi masalah

| Gejala | Solusi |
|---|---|
| Error 500 | Lihat `storage/logs/laravel-*.log`. Periksa izin `storage` dan `bootstrap/cache`, lalu `php artisan config:clear`. |
| Halaman putih atau CSS hilang | Pastikan document root `pluto-edukasi/public` dan folder `public/build` ikut terunggah. |
| "419 Page Expired" saat masuk | `APP_URL` harus sama persis dengan alamat yang dibuka (https). Jalankan `php artisan config:cache`. |
| Kode MFA selalu salah | Jam ponsel dan server harus tepat. Admin dapat mengatur ulang MFA pengguna di **Pengguna internal**. |
| Laporan berhenti di status "antre" | Cron belum berjalan (langkah 9). Cek dengan `php artisan schedule:list`. |
| Peta abu-abu | Kunci Google salah atau referrer tidak cocok. Kosongkan kunci untuk kembali ke OpenStreetMap. |
| QR atau PDF sertifikat kosong | Ekstensi `gd` belum aktif (langkah 1). |
| Pejabat melihat "di luar cakupan" | Periksa penugasan dan scope di **Pejabat & scope**, serta masa berlaku perjanjian data. |
| Event integrasi masuk dead letter | Menu **Aktivitas & sinkron › Dead letter** menampilkan alasannya; perbaiki data lalu **Putar ulang**. |
| Seeder berhenti "Allowed memory size … exhausted" | Sudah diperbaiki di paket ini: data demo kini ditulis bertahap dan cukup dengan batas memori 64 MB. Jika masih muncul, jalankan `php -d memory_limit=256M artisan migrate:fresh --seed --force`. |
| `php artisan` memakai PHP versi lama | Pakai jalur PHP 8.3 lengkap (langkah 1). |
| Migrasi gagal "1067 Invalid default value" | Sudah diperbaiki di paket ini (MySQL/MariaDB lama dengan `explicit_defaults_for_timestamp` mati). Jika sempat gagal di tengah, unggah ulang folder `database/migrations`, lalu jalankan `php artisan migrate:fresh --seed --force` (database baru, belum ada data penting). |

---

## Lampiran: hasil uji penerimaan

Skenario UAT dari SRS bagian uji penerimaan dijalankan otomatis (`tests/Feature/AcceptanceTest.php`) pada **SQLite** dan **MariaDB 10.11**. Hasilnya: semua lulus di kedua database. Seluruh rangkaian uji (UAT, uji CMS, uji laporan workshop, uji wilayah demo, dan uji asap semua endpoint) berisi 30 tes dengan 926 asersi.

| Kode | Skenario | Hasil |
|---|---|---|
| UAT-01 | Impor sekolah dua kali, registrasi ganda, rebutan seat terakhir | Lulus (tanpa duplikat) |
| UAT-02 | Jadwal 32 JP dan 25 kamar twin untuk 50 guru | Lulus |
| UAT-03 | QR presensi kedaluwarsa ditolak; sertifikat hanya bila memenuhi syarat | Lulus |
| UAT-04 | Invoice 50 × 12 × Rp100.000 = Rp60.000.000, bayar sebagian, webhook diputar ulang, seat berakhir dan dipindahkan | Lulus |
| UAT-05 | Alamat ambigu perlu verifikasi; perubahan titik diaudit; tidak ada lokasi palsu | Lulus |
| UAT-06 | Event sama dikirim dua kali dan event offline terlambat tercatat sekali; periode dikoreksi | Lulus |
| UAT-07 | Satu materi lima revisi dihitung satu; Player non-IFP tidak masuk KPI IFP | Lulus |
| UAT-08 | Dinas Bandung tidak dapat membuka sekolah kabupaten lain lewat URL, peta, API, cache, maupun ekspor | Lulus (403 dan tercatat di audit) |
| UAT-09 | Gubernur hanya agregat; token pejabat yang dicabut ditolak | Lulus |
| UAT-10 | Denominator nol tampil N/A; guru lintas workshop dihitung sekali | Lulus |
| UAT-11 | Alert satu kali per periode; sinkron terlambat memicu evaluasi ulang | Lulus |
| UAT-12 | Uji akses, MFA, backup dan restore, beban, penyamaran log, audit ekspor | Lulus |
| Wilayah demo | Setiap akun pejabat Jakarta Utara dan Bengkulu hanya melihat program dan sekolah wilayahnya; EO dan guru wilayah baru dapat masuk | Lulus |

Uji CMS (`tests/Feature/CmsTest.php`, 10 tes, lulus di kedua database):

| Skenario | Hasil |
|---|---|
| Lima halaman produk, berita, halaman, kontak, sitemap, robots, dan gambar tampil; nama lama tidak muncul | Lulus |
| Draf dan berita terjadwal tidak terlihat pengunjung, bisa dipratinjau staf CMS | Lulus |
| Markdown aman: `<script>`, atribut `onerror`, dan tautan `javascript:` dibuang | Lulus |
| Buat, terbitkan, pulihkan revisi; terbit/tarik tercatat di audit | Lulus |
| Hak akses: Keuangan, guru, dan pejabat ditolak; Dukungan hanya menangani pesan | Lulus |
| Formulir kontak: kolom jebakan bot, validasi persetujuan data, notifikasi ke tim | Lulus |
| Unggah gambar: diperkecil ke 2.400 px, berkas bukan gambar ditolak, gambar terpakai tidak bisa dihapus | Lulus |

Uji laporan workshop dan galeri (`tests/Feature/WorkshopReportTest.php`, 4 tes, v1.2):

| Skenario | Hasil |
|---|---|
| Data demo: 15 laporan terbit bergaleri, draf, terjadwal, workshop belum dilaporkan, berita umum bergaleri; seeder aman diulang | Lulus |
| Halaman `/kegiatan`, saringan wilayah, beranda, sitemap, kotak capaian (bisa disembunyikan), penampil foto | Lulus |
| Kerangka dari data workshop, unggah beberapa foto, urutan dan keterangan tersimpan, foto ganda ditolak, foto di galeri tidak bisa dihapus, pulihkan revisi | Lulus |
| Galeri di berita umum; halaman informasi tidak bisa dikaitkan ke workshop; hak akses Keuangan/Dukungan/Program | Lulus |

Uji tambahan:

- **Rebutan kursi** di MariaDB: 8 proses paralel mendaftar untuk 1 kursi tersisa. Hasilnya 1 terkonfirmasi dan 7 masuk daftar tunggu bernomor 1–7, tanpa kelebihan kuota.
- **Beban**: dashboard pejabat rata-rata 5–14 ms; 500 event telemetri diterima dalam ±1,2–1,5 detik.
- **Penelusuran UI** semua menu untuk 10 peran (termasuk Konten & situs): tanpa error JavaScript maupun API.
- **Instalasi dari zip** diuji dari nol: dengan data contoh, dan instalasi bersih lewat `hub:admin` (isi awal situs ikut terisi).
- Tiga bug yang ditemukan saat pengujian sudah diperbaiki: zona waktu penyimpanan tanggal (WIB), event materi yang salah masuk dead letter, dan ringkasan Portal Pemerintah yang kosong di ponsel.

---

Pluto Edukasi · Ekosistem Pluto Edukasi (Perangkat LUnak Tutorial Online) · powered by rucisoft.id
