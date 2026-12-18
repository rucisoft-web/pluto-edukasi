# Daftar akun demo Pluto Edukasi

Alamat masuk: **https://edukasi.rucisoft.id/masuk**
Kata sandi semua akun: **`PlutoDemo2026`**

- Akun internal dan pejabat memakai MFA. Dalam mode demo (`HUB_DEMO_MFA_HINT=true`), kode MFA ditampilkan di layar MFA, jadi tidak perlu aplikasi authenticator.
- Di halaman masuk, panel **Coba sebagai…** berisi akun-akun ini. Pilih satu, maka email dan kata sandi terisi otomatis.
- Semua nama pejabat dan sekolah adalah **data fiktif** untuk demo. NPSN demo berawalan 9.
- Data demo hanya dibuat jika `.env` berisi `HUB_DEMO_SEED=true` saat menjalankan `php artisan migrate --seed`. Sebelum dipakai dengan data asli, ikuti langkah 16 di panduan instalasi.

## Wilayah demo

| Wilayah | Program | Isi data |
|---|---|---|
| Kabupaten Bandung (Jawa Barat) | PGP-KBB-2026 | 31 kecamatan, 135 sekolah, 675 guru, 31 angkatan (9 selesai, 1 berlangsung, 3 registrasi, sisanya direncanakan) |
| **Kota Adm. Jakarta Utara (DKI Jakarta)** | PGP-JAKUT-2026 | 6 kecamatan, 48 sekolah, 288 guru, 12 angkatan (5 selesai, 1 registrasi, 6 direncanakan), 175 sertifikat |
| **Provinsi Bengkulu** | PGP-BKL-2026 | 10 kabupaten/kota (11 kecamatan), 55 sekolah, 330 guru, 11 angkatan (5 selesai, 1 berlangsung hari ini, 1 registrasi, 4 direncanakan), 175 sertifikat |

Setiap wilayah punya: titik sekolah di peta (sebagian belum dipetakan atau menunggu verifikasi), IFP dan perangkat Player, aktivitas guru harian sejak workshop, materi buatan guru, KPI dan targetnya, kontrak dan seat, tiga termin tagihan, perjanjian berbagi data, alert, tugas tindak lanjut, tiket dukungan, dan usulan sekolah baru.

## Tim PT SEN (portal `/app`)

| Peran | Email | Yang bisa dicoba |
|---|---|---|
| Superadmin | `admin@pluto-demo.id` | Semua menu, termasuk pengguna, pejabat & scope, token API, audit |
| Pengelola program | `program@pluto-demo.id` | Tiga program, workshop, peserta, presensi QR, penilaian, sertifikat |
| Keuangan | `keuangan@pluto-demo.id` | Kontrak, invoice. Jakarta Utara: termin 2 **terlambat**. Bengkulu: pembayaran **menunggu verifikasi** |
| Dukungan | `dukungan@pluto-demo.id` | Tiket (termasuk dari guru Jakarta Utara dan Bengkulu), alert, tugas teknis |
| Analis data | `analis@pluto-demo.id` | Aktivitas, perangkat, materi, peta, laporan |
| Konten & situs | `konten@pluto-demo.id` | CMS situs publik. **Laporan workshop**: 15 terbit, 1 terjadwal (BKL26-05), 1 draf (KBB26-09); KBB26-08 dan JKU26-05 belum dilaporkan |

Di dashboard internal, pilih program di kanan atas untuk berpindah antara Bandung, Jakarta Utara, dan Bengkulu.

## Pemerintah (portal `/pemerintah`)

Dashboard pejabat otomatis membuka program wilayahnya sendiri.

**DKI Jakarta / Jakarta Utara**

| Jabatan | Email | Cakupan |
|---|---|---|
| Gubernur DKI Jakarta | `gubernur@jakartaprov.pluto-demo.id` | Agregat provinsi DKI (tanpa nama guru) |
| Wali Kota Jakarta Utara | `walikota@jakut.pluto-demo.id` | Agregat dan ekspor Jakarta Utara |
| Kepala Sudin Pendidikan Wil. I Jakarta Utara | `kasudin@jakut.pluto-demo.id` | Detail guru, tindak lanjut, ekspor seluruh Jakarta Utara |
| Pengawas Koja–Cilincing | `pengawas.koja@jakut.pluto-demo.id` | Detail dan tindak lanjut Kec. Koja dan Cilincing (ada tugas pendampingan) |
| Kepala SD Negeri Koja 01 | `kepsek.koja01@jakut.pluto-demo.id` | Sekolahnya sendiri |

**Provinsi Bengkulu**

| Jabatan | Email | Cakupan |
|---|---|---|
| Gubernur Bengkulu | `gubernur@bengkuluprov.pluto-demo.id` | Agregat dan ekspor seluruh provinsi |
| Kadis Dikbud Provinsi | `kadisdik@bengkuluprov.pluto-demo.id` | Detail guru SMA/SMK, agregat, tindak lanjut, ekspor provinsi |
| Wali Kota Bengkulu | `walikota@kotabengkulu.pluto-demo.id` | Agregat Kota Bengkulu |
| Disdikbud Kota Bengkulu | `disdik@kotabengkulu.pluto-demo.id` | Detail guru SD/SMP dan tindak lanjut Kota Bengkulu |
| Pengawas SMA/SMK Rejang Lebong | `pengawas.curup@bengkuluprov.pluto-demo.id` | Kec. Curup (ada tugas pendampingan) |
| Kepala SMA Negeri 1 Ratu Agung | `kepsek.sma1ratuagung@bengkuluprov.pluto-demo.id` | Sekolahnya sendiri |

**Jawa Barat / Kabupaten Bandung**

| Jabatan | Email | Cakupan |
|---|---|---|
| Gubernur Jawa Barat | `gubernur@jabarprov.pluto-demo.id` | Agregat provinsi |
| Kadisdik Provinsi Jawa Barat | `kadisdik@jabarprov.pluto-demo.id` | Detail SMA/SMK provinsi |
| Bupati Bandung | `bupati@bandungkab.pluto-demo.id` | Agregat dan ekspor Kab. Bandung |
| Disdik Kab. Bandung | `disdik@bandungkab.pluto-demo.id` | Detail SD/SMP, tindak lanjut, ekspor |
| Pengawas Soreang | `pengawas.soreang@bandungkab.pluto-demo.id` | Kec. Soreang dan Kutawaringin |
| Kepala sekolah Soreang | `kepsek.soreang1@bandungkab.pluto-demo.id` | Sekolahnya sendiri |
| Mantan Kabid | `mantan.kabid@bandungkab.pluto-demo.id` | Penugasan dicabut: contoh akses yang ditolak |

## Event Organizer (portal `/app`)

| EO | Email | Wilayah |
|---|---|---|
| CV Bahari Event Nusantara | `fikri@bahari.eo.pluto-demo.id` | Jakarta Utara |
| CV Raflesia Organizer | `dewi@raflesia.eo.pluto-demo.id` | Bengkulu (angkatan ganjil) |
| PT Bumi Rafflesia Kreatif | `rio@bumirafflesia.eo.pluto-demo.id` | Bengkulu (angkatan genap) |
| CV Pasundan Kreasi Event | `operasional@eo.pluto-demo.id` | Kab. Bandung |
| PT Mitra Acara Priangan | `nadia@eo.pluto-demo.id` | Kab. Bandung |

## Guru (portal `/app`)

| Guru | Email | Keadaan |
|---|---|---|
| Hendra Maulana, SD Negeri Penjaringan 01 | `hendra.maulana@guru-jakut.pluto-demo.id` | Lulus angkatan JKU26-01, punya sertifikat |
| Ayu Purba, SD Negeri Cilincing 03 | `ayu.purba2@guru-jakut.pluto-demo.id` | Lulus angkatan JKU26-05 |
| Siti Kusuma, SD Negeri Pademangan 02 | `siti.kusuma@guru-jakut.pluto-demo.id` | Terdaftar di angkatan JKU26-06 (registrasi) |
| Leni Rosidi, SD Negeri 1 Ratu Agung | `leni.rosidi@guru-bengkulu.pluto-demo.id` | Lulus angkatan BKL26-01, punya sertifikat |
| Sahrul Effendi, SMP Negeri 1 Seluma | `sahrul.effendi@guru-bengkulu.pluto-demo.id` | Lulus angkatan BKL26-05 |
| Marlina Ramli, SMK Negeri 1 Kaur Selatan | `marlina.ramli@guru-bengkulu.pluto-demo.id` | Sedang ikut BKL26-06 (berlangsung): coba pindai QR presensi |
| Fauzan Bastari, SD Negeri 1 Tubei | `fauzan.bastari2@guru-bengkulu.pluto-demo.id` | Terdaftar di BKL26-07 (registrasi) |
| Rina Kartika, SD Negeri Harapan Bangsa | `rina.kartika@sdnharapan.sch.id` | Lulus KBB26-01, juga akun demo Studio/Kelas/Marketplace |
| Maman Kurniawan, SD Negeri Margaasih 2 | `maman.kurniawan@guru.pluto-demo.id` | Sedang ikut KBB26-10 (berlangsung) |

Daftar lengkap guru ada di **Guru** (portal internal) atau di menu **Guru** portal pemerintah untuk pejabat yang berwenang.

## Alur coba yang dianjurkan untuk wilayah baru

1. Masuk sebagai **Kasudin Jakarta Utara**: lihat ringkasan, peta 6 kecamatan, daftar sekolah dan guru, lalu ekspor laporan.
2. Masuk sebagai **Gubernur Bengkulu**: hanya angka agregat 10 kabupaten/kota. Menu Guru tidak muncul.
3. Masuk sebagai **Pengawas Curup**: buka **Tindak lanjut**, kerjakan tugas pendampingan.
4. Masuk sebagai **Program**: buka workshop **BKL26-06** (berlangsung), tampilkan QR presensi, lalu pindai dengan ponsel sebagai **Marlina Ramli**.
5. Masuk sebagai **Keuangan**: buka invoice Jakarta Utara yang terlambat, lalu verifikasi pembayaran Bengkulu yang masih menunggu.
6. Masuk sebagai **EO Raflesia**: lihat workshop Bengkulu yang ditangani.
7. Buka `/kegiatan` tanpa masuk: laporan kegiatan dari ketiga wilayah, saring per kabupaten/kota, buka laporan dan klik foto untuk memperbesar.
8. Masuk sebagai **Konten & situs** › **Laporan workshop**: tulis laporan JKU26-05 dari kotak *Workshop selesai yang belum punya laporan*, unggah beberapa foto sekaligus, isi keterangan, lalu terbitkan.

Foto kegiatan di data demo adalah **ilustrasi** (bertanda "Ilustrasi data demo"), bukan foto asli. Ganti dengan foto kegiatan sungguhan saat beralih ke data asli.
