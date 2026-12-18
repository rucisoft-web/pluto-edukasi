# Instalasi Pluto Edukasi dari GitHub (Terminal cPanel)

Panduan ini memasang Pluto Edukasi dari repo GitHub, lengkap dengan data demo, di hosting cPanel `pluto-edukasi.com`. Panduan lengkap untuk fitur, akun, dan pengaturan lain ada di `PANDUAN-INSTALASI.md`.

## Persiapan (sekali saja untuk semua aplikasi)

Semua perintah dijalankan di **Terminal** cPanel (atau SSH). Ganti `AKUNCPANEL` dengan nama akun cPanel Anda (lihat hasil `echo $HOME`).

### 1. Cek PHP, Git, dan Composer

```bash
php -v                     # harus 8.3 atau lebih baru
git --version
composer --version
php -m | grep -i -E "pdo_mysql|mbstring|gd|zip|sodium|fileinfo|curl"
```

- **PHP bukan 8.3:** ubah di cPanel › *MultiPHP Manager* / *Select PHP Version*. Bila Terminal tetap memakai versi lama, pakai jalur lengkap, misalnya `/opt/cpanel/ea-php83/root/usr/bin/php`, sebagai pengganti `php` di semua perintah dan di cron.
- **Composer belum ada:** pasang di folder home:

  ```bash
  mkdir -p ~/bin && cd ~/bin
  php -r "copy('https://getcomposer.org/installer', 'composer-setup.php');"
  php composer-setup.php --filename=composer
  rm composer-setup.php
  echo 'export PATH="$HOME/bin:$PATH"' >> ~/.bashrc && source ~/.bashrc
  composer --version
  ```

- **Git belum ada:** cPanel › *Git™ Version Control* biasanya tersedia. Bila perintah `git` tetap tidak ada di Terminal, minta penyedia hosting mengaktifkannya.
- **Node.js tidak diperlukan.** Aset tampilan hasil build (`public/build`) sudah disimpan di repo.

### 2. Buat database (per aplikasi)

cPanel › **MySQL® Database Wizard** › buat database dan user dengan nama di tabel bawah, beri **ALL PRIVILEGES**. Catat kata sandinya.

| Aplikasi | Database dan user | Alamat | Document root |
|---|---|---|---|
| Pluto Edukasi | `AKUNCPANEL_plutoedukasi` | `https://pluto-edukasi.com` | `public_html` → symlink ke `pluto-edukasi/public` |
| Pluto Bimbel | `AKUNCPANEL_plutobimbel` | `https://bimbel.pluto-edukasi.com` | `pluto-bimbel/public` |
| Pluto Studio | `AKUNCPANEL_plutostudio` | `https://studio.pluto-edukasi.com` | `pluto-studio/public` |
| Pluto Kelas | `AKUNCPANEL_plutokelas` | `https://kelas.pluto-edukasi.com` | `pluto-kelas/public` |
| Pluto Marketplace | `AKUNCPANEL_plutomk` | `https://market.pluto-edukasi.com` | `pluto-marketplace/public` |

Bila aplikasi sudah terpasang dari zip, database lama dipakai apa adanya. Jangan buat yang baru.

### 3. Buat subdomain dan SSL

cPanel › **Domains** › **Create A New Domain** untuk keempat subdomain. Hapus centang *Share document root*, lalu isi Document Root sesuai tabel. Setelah itu cPanel › **SSL/TLS Status** › centang domain utama, `www`, dan keempat subdomain › **Run AutoSSL**.

> Jangan pernah meng-clone aplikasi ke dalam `public_html`. Hanya folder `public` yang boleh terbuka ke internet. `.env`, `storage`, `vendor`, dan `.git` harus tetap di luar.

## Pluto Edukasi

Repo: `https://github.com/rucisoft-web/pluto-edukasi` · Folder: `~/pluto-edukasi` · Alamat: `https://pluto-edukasi.com`

### A. Instalasi baru

**1. Ambil source code dan pasang library PHP**

```bash
cd ~
git clone https://github.com/rucisoft-web/pluto-edukasi.git pluto-edukasi
cd ~/pluto-edukasi
git config core.fileMode false
composer install --no-dev --optimize-autoloader
```

Bila Composer kehabisan memori, jalankan `COMPOSER_MEMORY_LIMIT=-1 composer install --no-dev --optimize-autoloader`.

**2. Atur `.env`**

```bash
cp .env.example .env
nano .env
```

Ubah atau tambahkan baris berikut (simpan dengan `Ctrl+O`, `Enter`, `Ctrl+X`):

```ini
APP_ENV=production
APP_DEBUG=false
APP_URL=https://pluto-edukasi.com

DB_DATABASE=AKUNCPANEL_plutoedukasi
DB_USERNAME=AKUNCPANEL_plutoedukasi
DB_PASSWORD=kata-sandi-database

PLUTO_STUDIO_URL=https://studio.pluto-edukasi.com
PLUTO_PLAYER_URL=https://studio.pluto-edukasi.com/player
PLUTO_KELAS_URL=https://kelas.pluto-edukasi.com
PLUTO_MARKETPLACE_URL=https://market.pluto-edukasi.com
PLUTO_BIMBEL_URL=https://bimbel.pluto-edukasi.com

SESSION_SECURE_COOKIE=true
LOG_LEVEL=warning

# Data demo tetap aktif
PLUTO_DEMO_LOGIN=true
HUB_DEMO_MFA_HINT=true
HUB_DEMO_SEED=true
```

Lalu buat kunci aplikasi dan kunci izin berkas:

```bash
php artisan key:generate --force
chmod 600 .env
chmod -R 775 storage bootstrap/cache
```

**3. Buat tabel dan data demo**

```bash
php artisan migrate --seed --force
```

Proses ini bisa memakan waktu 1 sampai 2 menit.

**4. Arahkan domain utama ke folder `public`**

Pluto Edukasi dipasang di **domain utama**. Document root domain utama cPanel selalu `public_html`, jadi `public_html` diganti menjadi symlink ke folder `public` aplikasi. Lewati langkah ini bila `public_html` sudah berupa symlink ke `~/pluto-edukasi/public`.

```bash
cd ~
ls -la public_html                          # bila sudah "public_html -> .../pluto-edukasi/public", lewati
tar -czf ~/cadangan-public_html-$(date +%Y%m%d).tar.gz public_html
mv public_html public_html.lama
ln -s $HOME/pluto-edukasi/public public_html
ls -la ~ | grep public_html                 # harus: public_html -> /home/AKUNCPANEL/pluto-edukasi/public
```

Bila hosting menolak symlink (403 atau *Symbolic link not allowed*), lihat `PANDUAN-DOMAIN-UTAMA.md` bagian "Cara cadangan bila symlink ditolak hosting".

**5. Optimasi**

```bash
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

Jalankan ulang tiga perintah ini setiap kali `.env` diubah.

**6. Cron (wajib: antrean laporan, alert, cadangan database harian)**

cPanel › **Cron Jobs** › tambahkan, setiap menit (`* * * * *`):

```bash
cd /home/AKUNCPANEL/pluto-edukasi && php artisan schedule:run >> /dev/null 2>&1
```

Cukup **satu** baris cron untuk aplikasi ini.

**7. Uji coba**

Buka `https://pluto-edukasi.com`. Masuk lewat panel **Coba sebagai…** di halaman masuk. Kata sandi semua akun demo: `PlutoDemo2026`. Akun internal memakai MFA; kodenya tampil di layar selama `HUB_DEMO_MFA_HINT=true`. Daftar lengkap: `DAFTAR-AKUN-DEMO.md`.

### B. Sudah terpasang dari zip: pindah ke Git

Data, `.env`, dan berkas unggahan tetap dipakai. Folder lama disimpan sebagai cadangan.

```bash
cd ~/pluto-edukasi
php artisan hub:backup
php artisan down

cd ~
mv pluto-edukasi pluto-edukasi.zip-lama
git clone https://github.com/rucisoft-web/pluto-edukasi.git pluto-edukasi
cp pluto-edukasi.zip-lama/.env pluto-edukasi/.env
cp -a pluto-edukasi.zip-lama/storage/. pluto-edukasi/storage/

cd ~/pluto-edukasi
git config core.fileMode false
composer install --no-dev --optimize-autoloader
chmod 600 .env
chmod -R 775 storage bootstrap/cache
php artisan migrate --force
php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan up
```

Jalur folder tetap `~/pluto-edukasi`, jadi document root, symlink `public_html`, dan cron tidak perlu diubah. Setelah situs dicek berjalan normal selama beberapa hari, folder `~/pluto-edukasi.zip-lama` boleh dihapus.

### C. Memperbarui ke versi terbaru

```bash
cd ~/pluto-edukasi
php artisan hub:backup
php artisan down
git pull --ff-only
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan up
```

`git pull` tidak menyentuh `.env` dan berkas di `storage/`. Bila `git pull` menolak karena ada berkas yang diubah langsung di server, lihat dulu dengan `git status`. Simpan perubahan itu bila perlu, lalu kembalikan berkasnya dengan `git checkout -- NAMA-BERKAS` dan ulangi.

## Mengatasi masalah

| Gejala | Penyebab dan solusi |
|---|---|
| `git clone` meminta username/kata sandi | Repo sudah diubah menjadi *private*. Buat *Personal access token* (fine-grained, izin *Contents: Read*) di GitHub › Settings › Developer settings, lalu clone dengan `git clone https://TOKEN@github.com/rucisoft-web/NAMA-REPO.git`. |
| `composer: command not found` | Pasang Composer (Persiapan langkah 1), atau jalankan `php ~/bin/composer ...`. |
| `Your requirements could not be resolved` / PHP terlalu lama | Terminal memakai PHP lama. Jalankan Composer dengan PHP 8.3: `/opt/cpanel/ea-php83/root/usr/bin/php ~/bin/composer install --no-dev -o`. |
| Halaman putih / Error 500 | Lihat `storage/logs/laravel.log`. Biasanya izin folder (`chmod -R 775 storage bootstrap/cache`) atau `.env` belum diisi. |
| 419 Page Expired saat masuk | `APP_URL` tidak sama persis dengan alamat yang dibuka (http/https, www). Perbaiki lalu `php artisan config:cache`. |
| Tampilan tanpa gaya (CSS hilang) | Pastikan document root menunjuk ke folder `public` dan folder `public/build` ada (`ls public/build`). |
| Perubahan `.env` tidak berpengaruh | Jalankan `php artisan config:cache`. |
| Laporan/ekspor tetap "antre" | Cron belum dipasang atau jalurnya salah. |
