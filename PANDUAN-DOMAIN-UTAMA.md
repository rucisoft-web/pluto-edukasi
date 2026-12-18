# Memasang Pluto Edukasi di Domain Utama (cPanel)

Panduan ini menjadikan **Pluto Edukasi v1.2** sebagai situs utama di domain root, misalnya `https://pluto-edukasi.com`, **dengan data demo tetap aktif**. Produk lain (Studio, Kelas, Marketplace, Bimbel) tetap di subdomain masing-masing.

Contoh di sini memakai `pluto-edukasi.com` dan akun cPanel `AKUNCPANEL`. Ganti dengan milik Anda. Langkah dasar (database, cron, uji coba, akun demo) tetap mengikuti `PANDUAN-INSTALASI.md`; panduan ini hanya menjelaskan bagian yang berbeda.

---

## Jawaban singkat: dipasang di `public_html`?

**Jangan mengekstrak aplikasi ke dalam `public_html`.** Semua isi `public_html` dapat dibuka dari internet, termasuk `.env` (kata sandi database, `APP_KEY`), `storage/` (log, cadangan database harian), dan `vendor/`. Satu kesalahan aturan `.htaccess` cukup untuk membocorkan semuanya.

Susunan yang aman:

```
/home/AKUNCPANEL/
├── pluto-edukasi/            ← aplikasi lengkap, TIDAK bisa dibuka dari web
│   ├── .env
│   ├── storage/  vendor/  app/ ...
│   └── public/               ← hanya folder ini yang dibuka web
├── public_html  →  pluto-edukasi/public   (symlink)
├── pluto-bimbel/public       ← subdomain bimbel.pluto-edukasi.com
├── pluto-kelas/public        ← subdomain kelas.pluto-edukasi.com
├── pluto-studio/public       ← subdomain studio.pluto-edukasi.com
└── pluto-marketplace/public  ← subdomain market.pluto-edukasi.com
```

`pluto-edukasi.com` adalah domain utama akun cPanel, dan document root domain utama selalu `public_html` dan tidak bisa diubah dari menu Domains. Karena itu `public_html` diganti menjadi **symlink** (jalan pintas) ke `~/pluto-edukasi/public`. Hasilnya sama dengan mengarahkan document root ke folder `public`.

---

## Langkah 0. Periksa sebelum mulai

1. **Domain.** `pluto-edukasi.com` adalah domain utama akun cPanel ini (document root `/public_html`), jadi semua langkah di bawah berlaku, termasuk symlink di langkah 3. Pastikan DNS `pluto-edukasi.com` dan `www.pluto-edukasi.com` mengarah ke IP server cPanel (cPanel › **Zone Editor**, atau di tempat Anda membeli domain).
2. **Subdomain lain tidak boleh berada di dalam `public_html`.** Di daftar Domains, lihat kolom document root setiap subdomain. Menurut panduan masing-masing produk, seharusnya `pluto-bimbel/public`, `pluto-kelas/public`, dan seterusnya (di luar `public_html`). Bila ada subdomain yang document root-nya `public_html/...`, pindahkan dulu foldernya ke luar `public_html` dan ubah document root-nya. Kalau tidak, subdomain itu ikut hilang saat `public_html` diganti.
3. **Email dan layanan lain.** Mengganti `public_html` tidak memengaruhi email, database, maupun subdomain yang foldernya di luar `public_html`.

---

## Langkah 1. Cadangkan isi `public_html` lama

Di **Terminal** cPanel:

```bash
cd ~
ls -la public_html
tar -czf ~/cadangan-public_html-$(date +%Y%m%d).tar.gz public_html
```

Unduh berkas `cadangan-public_html-*.tar.gz` lewat File Manager dan simpan di komputer Anda.

---

## Langkah 2. Pasang aplikasi di luar `public_html`

### 2a. Instalasi baru

Ikuti `PANDUAN-INSTALASI.md` langkah 1, 3, 4, 5, 6, dan 7 **Pilihan A (dengan data demo)**:

```bash
cd ~
unzip -q pluto-edukasi-v1.2.zip          # menghasilkan ~/pluto-edukasi
cd ~/pluto-edukasi
cp .env.example .env
nano .env                                 # lihat langkah 4 untuk isinya
php artisan key:generate --force
chmod -R 775 storage bootstrap/cache
php artisan migrate --seed --force
```

### 2b. Sudah terpasang di subdomain `edukasi.rucisoft.id`

Folder `~/pluto-edukasi` dan database dipakai apa adanya, tidak perlu instalasi ulang. Cadangkan dulu:

```bash
cd ~/pluto-edukasi && php artisan hub:backup
```

Lalu lanjut ke langkah 3.

---

## Langkah 3. Arahkan domain utama ke `pluto-edukasi/public`

```bash
cd ~
mv public_html public_html.lama           # simpan isi lama, jangan dihapus dulu
ln -s /home/AKUNCPANEL/pluto-edukasi/public public_html
ls -la ~ | grep public_html               # harus tampil: public_html -> /home/AKUNCPANEL/pluto-edukasi/public
```

Ganti `AKUNCPANEL` dengan nama akun cPanel Anda (lihat hasil `echo $HOME`). Gunakan jalur lengkap, bukan `~`.

> **Bila hosting menolak symlink** (muncul *403 Forbidden* atau *Symbolic link not allowed*), pakai cara cadangan di akhir dokumen, atau minta penyedia hosting mengubah document root domain utama ke `/home/AKUNCPANEL/pluto-edukasi/public`. Banyak penyedia bersedia melakukannya lewat tiket.

**Jangan** memakai `.htaccess` di folder `pluto-edukasi` sebagai pengganti cara ini untuk domain utama. Berkas itu hanya cadangan dan tetap mengharuskan seluruh aplikasi berada di dalam folder web.

---

## Langkah 4. Pengaturan `.env` untuk domain utama

```bash
cd ~/pluto-edukasi
nano .env
```

| Baris | Nilai | Alasan |
|---|---|---|
| `APP_URL` | `https://pluto-edukasi.com` | Harus sama persis dengan alamat yang dibuka. Bila beda, login gagal "419 Page Expired" |
| `APP_ENV` | `production` | |
| `APP_DEBUG` | **`false`** | `true` menampilkan isi `.env` dan jalur server saat terjadi error. Jangan pernah `true` di domain publik |
| `LOG_LEVEL` | `warning` | |
| `SESSION_SECURE_COOKIE` | `true` | Cookie sesi hanya dikirim lewat HTTPS |
| `SESSION_DOMAIN` | `null` (biarkan) | Sesi hanya berlaku di `pluto-edukasi.com`, tidak bocor ke subdomain produk lain |
| `PLUTO_DEMO_LOGIN` | `true` | **Tetap demo**, sesuai keputusan Anda |
| `HUB_DEMO_MFA_HINT` | `true` | Tetap demo |
| `HUB_DEMO_SEED` | `true` | Tetap demo |
| `PLUTO_STUDIO_URL` dst. | `https://studio.pluto-edukasi.com`, `https://studio.pluto-edukasi.com/player`, `https://kelas.pluto-edukasi.com`, `https://market.pluto-edukasi.com`, `https://bimbel.pluto-edukasi.com` | Produk lain di subdomain pluto-edukasi.com (langkah 8b) |
| `MAIL_MAILER` | `log` (biarkan) | Selama demo, email tidak benar-benar dikirim |

Bila memakai Google Maps, ubah pembatasan *HTTP referrer* kunci browser di Google Cloud Console menjadi `https://pluto-edukasi.com/*` (dan `https://www.pluto-edukasi.com/*`).

Simpan, lalu:

```bash
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

---

## Langkah 5. Izin folder

```bash
cd ~
chmod 600 ~/pluto-edukasi/.env            # hanya pemilik akun yang bisa membaca
chmod -R 775 ~/pluto-edukasi/storage ~/pluto-edukasi/bootstrap/cache
find ~/pluto-edukasi -type f -name "*.php" -perm /o+w -exec chmod o-w {} \;
```

Jangan memakai `chmod 777` di mana pun.

---

## Langkah 6. SSL dan pengalihan `www`

1. cPanel › **SSL/TLS Status** › centang `pluto-edukasi.com` dan `www.pluto-edukasi.com` › **Run AutoSSL**. Tunggu sampai bergembok hijau.
2. cPanel › **Domains** › nyalakan **Force HTTPS Redirect** untuk `pluto-edukasi.com`.
3. Pilih satu alamat resmi. Disarankan **tanpa `www`**: cPanel › **Domains** › **Redirects**, *Permanent (301)*, dari `www.pluto-edukasi.com` ke `https://pluto-edukasi.com`.

> AutoSSL membuat berkas sementara di `public_html/.well-known/`, yang kini berada di `pluto-edukasi/public/.well-known/`. Ini normal dan dilayani langsung oleh server; jangan dihapus saat proses SSL berjalan.

---

## Langkah 7. Batas unggahan dan cron

- **Batas unggahan**: `public/.user.ini` sudah ikut. Bila tidak berpengaruh, cPanel › **MultiPHP INI Editor**, pilih domain `pluto-edukasi.com`, isi nilai yang sama seperti di `PANDUAN-INSTALASI.md` langkah 10.
- **Cron** (wajib, setiap menit). Bila sebelumnya sudah ada untuk subdomain, tidak perlu diubah karena jalurnya sama:

```bash
cd ~/pluto-edukasi && php artisan schedule:run >> /dev/null 2>&1
```

Pastikan hanya **satu** baris cron untuk Pluto Edukasi.

---

## Langkah 8. Alamat lama `edukasi.rucisoft.id` (bila ada)

Bila Pluto Edukasi sebelumnya di subdomain:

1. cPanel › **Domains** › **Redirects** › *Permanent (301)*, dari `edukasi.rucisoft.id` ke `https://pluto-edukasi.com`, pilih **Wild Card Redirect** agar `/verifikasi/...` dan tautan lama ikut terbawa.
2. Bila ada `hub.rucisoft.id`, arahkan juga langsung ke `https://pluto-edukasi.com` (bukan ke `edukasi`, agar tidak dua kali dialihkan).
3. **Integrasi API**: pengalihan 301 tidak cocok untuk permintaan `POST` (telemetri, sinkron Player, webhook pembayaran). Perbarui alamat Pluto Edukasi di aplikasi pengirim dan di dasbor payment gateway menjadi `https://pluto-edukasi.com/api/v1/...`. Untuk mencari yang masih memakai alamat lama:

```bash
grep -rn "edukasi.rucisoft.id\|hub.rucisoft.id" ~/pluto-*/.env
```

Setelah mengubah `.env` aplikasi lain, jalankan `php artisan config:cache` di folder aplikasi itu.

---

## Langkah 8b. Pindahkan subdomain produk ke `pluto-edukasi.com`

Semua produk mengikuti merek domain utama:

| Produk | Alamat baru | Folder (document root) |
|---|---|---|
| Pluto Bimbel | `bimbel.pluto-edukasi.com` | `pluto-bimbel/public` |
| Pluto Kelas | `kelas.pluto-edukasi.com` | `pluto-kelas/public` |
| Pluto Studio (dan Player) | `studio.pluto-edukasi.com` | `pluto-studio/public` |
| Pluto Marketplace | `market.pluto-edukasi.com` | `pluto-marketplace/public` |

Folder dan database tiap produk **tidak dipindah**; hanya alamatnya yang berubah.

1. **Buat subdomain.** cPanel › **Domains** › **Create A New Domain**, isi alamat baru, hapus centang *Share document root*, isi Document Root sesuai tabel. Ulangi untuk keempat produk. (Bila produk belum terpasang, ikuti panduan instalasi produk itu dengan alamat baru ini.)
2. **SSL.** cPanel › **SSL/TLS Status** › centang keempat subdomain baru › **Run AutoSSL**.
3. **Ganti alamat di semua `.env` sekaligus.** Cadangkan dulu, lalu ganti:

   ```bash
   cd ~
   for f in ~/pluto-*/.env; do cp "$f" "$f.bak-$(date +%Y%m%d)"; done
   sed -i -e 's#https://\(edukasi\|hub\)\.rucisoft\.id#https://pluto-edukasi.com#g' \
          -e 's#\(studio\|kelas\|market\|bimbel\)\.rucisoft\.id#\1.pluto-edukasi.com#g' ~/pluto-*/.env
   grep -n "APP_URL\|PLUTO_.*_URL" ~/pluto-*/.env
   ```

   Hasil `grep` harus menampilkan `APP_URL` tiap produk dengan alamat barunya, dan semua `PLUTO_*_URL` sudah berakhiran `pluto-edukasi.com`. Alamat email pengirim (`MAIL_FROM_ADDRESS`) tidak ikut diubah.
4. **Muat ulang konfigurasi tiap produk:**

   ```bash
   for d in ~/pluto-bimbel ~/pluto-kelas ~/pluto-studio ~/pluto-marketplace ~/pluto-edukasi; do
     [ -f "$d/artisan" ] && (cd "$d" && php artisan config:cache && php artisan route:cache && php artisan view:cache)
   done
   ```

5. **Alamat lama `*.rucisoft.id`.** Jangan langsung dihapus. Perangkat IFP, Pluto Player, dan berkas yang sudah dibagikan mungkin masih menyimpan alamat lama, dan pengalihan 301 tidak cocok untuk permintaan `POST` (sinkron, telemetri).
   - Selama masa peralihan (misalnya 1–3 bulan), biarkan subdomain lama tetap ada dengan document root folder yang sama, sehingga keduanya melayani aplikasi yang sama.
   - Setelah semua perangkat dan integrasi memakai alamat baru, ganti subdomain lama menjadi pengalihan *Permanent (301)*, *Wild Card Redirect*, ke alamat baru.
   - Bila `rucisoft.id` dikelola di akun cPanel lain, atur subdomain lama dan pengalihannya di akun itu.
6. **Google Maps** (bila dipakai di produk lain): tambahkan referrer alamat baru pada kunci browsernya.

---

### Tautan dari Bimbel, Studio, Kelas, dan Marketplace

Pada paket yang ada saat ini (Bimbel v1.0, Studio v1.1, Kelas v1.1, Marketplace v1.0), kaki halaman hanya menulis teks "Pluto Edukasi" tanpa tautan, dan tidak ada pengaturan alamat Pluto Edukasi. Bila tautan ke `https://pluto-edukasi.com` sudah Anda tambahkan sendiri di server, cukup pastikan alamatnya `https://pluto-edukasi.com` (tanpa `www`, dengan `https`). Bila belum, tautan itu perlu ditambahkan di kode tiap produk.

---

## Langkah 9. Uji keamanan setelah pemasangan

Buka alamat-alamat ini di browser. **Semua harus gagal** (403 atau 404). Bila ada yang menampilkan isi berkas, berhenti dan periksa langkah 3.

| Alamat | Hasil yang benar |
|---|---|
| `https://pluto-edukasi.com/.env` | 403/404 |
| `https://pluto-edukasi.com/storage/logs/laravel.log` | 404 |
| `https://pluto-edukasi.com/vendor/autoload.php` | 404 |
| `https://pluto-edukasi.com/artisan` | 404 |

Lalu yang **harus berhasil**:

| Alamat | Hasil |
|---|---|
| `https://pluto-edukasi.com` | Beranda Pluto Edukasi, bergembok |
| `http://pluto-edukasi.com` dan `https://www.pluto-edukasi.com` | Dialihkan ke `https://pluto-edukasi.com` |
| `https://pluto-edukasi.com/masuk` | Halaman masuk dengan panel **Coba sebagai…** |
| `https://pluto-edukasi.com/up` | Status aplikasi sehat |
| `https://bimbel.pluto-edukasi.com` dan subdomain produk lain | Tampil normal, bergembok |

Setelah semua lancar beberapa hari, folder `~/public_html.lama` boleh dihapus (cadangannya sudah ada di langkah 1).

---

## Catatan keamanan: mode demo di domain utama

Anda memilih tetap memakai data demo. Itu wajar untuk tahap peragaan, tetapi perlu disadari bahwa di domain publik:

1. **Siapa pun bisa masuk sebagai Superadmin.** Panel "Coba sebagai…" mengisi email dan kata sandi `PlutoDemo2026`, dan kode MFA ditampilkan di layar. Pengunjung mana pun dapat membuat pengguna, membuat token API, dan mengubah pengaturan.
2. **Isi situs publik bisa diubah orang lain.** Akun demo *Konten & situs* dan *Superadmin* bisa mengubah beranda, halaman produk, dan berita. Karena Pluto Edukasi kini wajah domain utama, ubahan iseng langsung terlihat semua orang.
3. **Token demo bersifat publik.** Token `pms_demo_<sumber>_2026` tertulis di dokumentasi, sehingga siapa pun bisa mengirim data telemetri palsu.
4. **Jangan memasukkan data asli** (data guru, sekolah, invoice, atau bukti transfer sungguhan) selama mode demo aktif. Semua yang masuk dapat dilihat siapa pun yang memakai akun demo.

Langkah pengaman yang disarankan selama demo:

- **Pulihkan data demo setiap malam** agar ubahan iseng hilang sendiri. Tambahkan cron kedua, setiap hari pukul 03:00 (`0 3 * * *`):

  ```bash
  cd ~/pluto-edukasi && php artisan migrate:fresh --seed --force >> /dev/null 2>&1 && php artisan config:cache >> /dev/null 2>&1
  ```

  Perintah ini **menghapus seluruh isi database** lalu mengisi ulang data demo, termasuk 15 contoh laporan kegiatan dan fotonya. Laporan, berita, dan foto yang Anda tulis sendiri selama mode demo ikut terhapus setiap malam. Hapus cron ini sebelum memakai data asli.
- Pantau **Jejak audit** di portal internal untuk melihat siapa mengubah apa.
- Tetap simpan `APP_DEBUG=false`, HTTPS wajib, dan `.env` di luar folder web. Mode demo hanya membuka akun contoh, bukan berkas server.
- Biarkan `MAIL_MAILER=log` agar akun demo tidak bisa dipakai mengirim email ke luar.

### Saat beralih ke data asli

1. Hapus cron pemulihan malam.
2. Di `.env`: `PLUTO_DEMO_LOGIN=false`, `HUB_DEMO_MFA_HINT=false`, `HUB_DEMO_SEED=false`.
3. Mulai bersih: `php artisan migrate:fresh --force` lalu `php artisan hub:admin admin@rucisoft.id "Admin Pluto Edukasi"` (lihat `PANDUAN-INSTALASI.md` Pilihan B).
4. Isi `HUB_PAYMENT_WEBHOOK_SECRET` dan pengaturan email asli, lalu `php artisan config:cache`.
5. Tinjau dan terbitkan halaman **Kebijakan privasi**.
6. Foto kegiatan pada data demo adalah ilustrasi. Setelah mulai bersih, tulis laporan workshop asli di **Situs & CMS** › **Laporan workshop** dengan foto kegiatan sungguhan.

---

## Memperbarui versi nanti

Sama seperti `PANDUAN-INSTALASI.md` langkah 18. Dari v1.1 ke v1.2 (laporan workshop dan galeri foto), setelah `php artisan migrate --force` jalankan juga `php artisan db:seed --class=LaporanWorkshopDemoSeeder --force` agar contoh laporan kegiatan muncul di `https://pluto-edukasi.com/kegiatan`. Symlink `public_html` tidak perlu diubah karena tetap menunjuk ke `~/pluto-edukasi/public`. Jangan mengekstrak zip versi baru ke dalam `public_html`.

---

## Cara cadangan bila symlink ditolak hosting

Pakai cara ini hanya bila langkah 3 gagal dan penyedia hosting tidak bisa mengubah document root.

1. Salin **isi** folder `public` (bukan folder aplikasinya) ke `public_html`:

   ```bash
   mkdir ~/public_html
   cp -a ~/pluto-edukasi/public/. ~/public_html/
   ```

2. Ubah `~/public_html/index.php` agar menunjuk ke folder aplikasi. Ganti tiga jalur `__DIR__.'/../` menjadi `__DIR__.'/../pluto-edukasi/`:

   ```bash
   sed -i "s#__DIR__.'/../#__DIR__.'/../pluto-edukasi/#g" ~/public_html/index.php
   grep pluto-edukasi ~/public_html/index.php     # harus muncul 3 baris
   ```

3. Lanjutkan langkah 4 sampai 9.

Kekurangannya: **setiap pembaruan versi**, folder `public` (terutama `public/build`) harus disalin ulang ke `public_html` dan langkah 2 diulang. Kalau lupa, tampilan bisa rusak atau CSS hilang.

---

## Mengatasi masalah

| Gejala | Solusi |
|---|---|
| 403 Forbidden di domain utama | Symlink ditolak hosting. Pakai cara cadangan atau minta hosting mengubah document root |
| Subdomain produk lain ikut hilang | Document root-nya berada di dalam `public_html`. Kembalikan dari `~/public_html.lama` dan ubah document root-nya ke luar `public_html` (langkah 0) |
| "419 Page Expired" saat masuk | `APP_URL` belum `https://pluto-edukasi.com`, atau dibuka lewat `www`. Perbaiki lalu `php artisan config:cache` |
| AutoSSL gagal | Pastikan DNS `pluto-edukasi.com` dan `www` mengarah ke server ini dan folder `.well-known` dapat dibuat di `pluto-edukasi/public` |
| Telemetri atau webhook berhenti masuk | Aplikasi pengirim masih memakai alamat lama (langkah 8 butir 3) |
| Peta abu-abu setelah pindah | Referrer kunci Google Maps belum ditambah `https://pluto-edukasi.com/*` |

---

Pluto Edukasi · Ekosistem Pluto Edukasi (Perangkat LUnak Tutorial Online) · powered by rucisoft.id
