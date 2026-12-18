# Pluto Edukasi v1.3

> **Instalasi dari GitHub lewat Terminal cPanel:** lihat [INSTALASI-DARI-GITHUB.md](INSTALASI-DARI-GITHUB.md).

Dahulu bernama Pluto Hub. Situs publik ber-CMS untuk produk ekosistem Pluto (Studio, Kelas, Marketplace, Bimbel, format .pluto)
sekaligus pusat kendali program pelatihan guru dan implementasi pembelajaran digital ekosistem Pluto Edukasi (PT SEN):
registrasi & angkatan workshop, kehadiran QR, asesmen & sertifikat, hak layanan & tagihan, peta sekolah,
telemetri Studio/Player/Kelas/Marketplace, KPI, alert & tindak lanjut, serta **Government Portal** untuk
gubernur, bupati, dinas, pengawas, dan kepala sekolah sesuai scope wilayah/jenjang.

Stack: Laravel 13 (PHP 8.3) · Vue 3 + TypeScript (Vite) · MySQL/MariaDB · Leaflet/OpenStreetMap atau Google Maps.

- Pemasangan di cPanel: **PANDUAN-INSTALASI.md**
- Spesifikasi API v1: `public/openapi.yaml` (tersaji di `/openapi.yaml`)
- Uji penerimaan SRS Bab 19: `tests/Feature/AcceptanceTest.php` (UAT-01 … UAT-12); CMS: `tests/Feature/CmsTest.php`
- CMS: menu **Situs & CMS** di `/app` (peran *Konten & situs*); isi awal produk di `database/seeders/CmsSeeder.php`
- v1.2: **Laporan workshop** (berita yang terhubung ke data workshop, halaman publik `/kegiatan`) dan **galeri foto** berketerangan untuk semua berita; uji `tests/Feature/WorkshopReportTest.php`; contoh data `database/seeders/LaporanWorkshopDemoSeeder.php` (foto berupa ilustrasi demo)
- Pengenal teknis lama sengaja dipertahankan (prefiks `HUB_`, token `hub_`/`pms_`/`pmd_`, perintah `hub:*`) agar kontrak integrasi tidak berubah
- Perintah: `hub:admin`, `hub:alerts`, `hub:recompute`, `hub:backup`, `hub:restore`

Pengembangan (bukan untuk server produksi):

```bash
composer install && npm install && npm run build
cp .env.example .env && php artisan key:generate
php artisan migrate --seed          # data demo Kab. Bandung
php artisan test                    # SQLite
TEST_MYSQL=1 php artisan test       # MySQL/MariaDB dari .env
```

Ekosistem Pluto Edukasi (Perangkat LUnak Tutorial Online) · powered by rucisoft.id

## v1.3: tema dan logo seragam

Tema seragam ekosistem Pluto Edukasi: logo P putih di kotak gradasi biru (#2BB6EE→#0A6CC2) dengan titik emas #FDB913, palet navy #0A3F7A, biru #0A6CC2, biru muda #009DDC, emas #FDB913; berlaku sama di Pluto Edukasi, Studio, Kelas, Marketplace, dan Bimbel.
Favicon, ikon PWA (192/512), dan logo di header memakai berkas `public/pluto-icon.svg` yang sama.
