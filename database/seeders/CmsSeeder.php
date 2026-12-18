<?php

namespace Database\Seeders;

use App\Models\CmsMedia;
use App\Models\CmsPost;
use App\Models\CmsProduct;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * Isi awal situs publik (bukan data demo): halaman lima produk ekosistem dan halaman "Tentang".
 * Hanya berjalan bila tabel produk CMS masih kosong, jadi aman dijalankan ulang dan tidak menimpa suntingan tim.
 */
class CmsSeeder extends Seeder
{
    public function run(): void
    {
        if (CmsProduct::exists()) {
            return;
        }
        $img = fn (string $k, string $alt) => $this->media($k, $alt);
        $studio = config('hub.studio_url');

        $products = [
            [
                'slug' => 'pluto-studio', 'name' => 'Pluto Studio', 'icon' => '🎨', 'color' => '#0A6CC2', 'sort' => 10,
                'tagline' => 'Susun materi interaktif untuk layar kelas, dibantu AI',
                'summary' => 'Pluto Studio adalah tempat guru menyusun Pluto Media: materi pelajaran interaktif yang diputar di layar interaktif (IFP) kelas. Materi disusun bertahap, ditelaah rekan, lalu diekspor menjadi berkas .pluto yang bisa dipakai tanpa internet.',
                'app_url' => $studio, 'cta_label' => 'Buka Pluto Studio',
                'audiences' => ['Guru', 'Penelaah', 'Kurator', 'Admin sekolah'],
                'hero' => $img('studio-editor', 'Editor Pluto Studio: materi "Mengenal Pecahan" dengan daftar layar, kanvas, dan tujuan pembelajaran'),
                'gallery' => [$img('studio-beranda', 'Beranda guru di Pluto Studio dengan alur Rencana, Rancang, Tinjau, Validasi, Ekspor'), $img('pluto-player', 'Pluto Player: pustaka materi di perangkat, bisa disaring per kelas, mapel, dan guru')],
                'features' => [
                    ['icon' => '🧩', 'title' => 'Editor layar interaktif', 'text' => 'Teks, gambar, audio, video, bacaan bersuara, tabel, kartu, hotspot, papan tulis, dan aktivitas seret-lepas dalam satu kanvas.'],
                    ['icon' => '✨', 'title' => 'Dibantu AI', 'text' => 'AI membantu menyusun draf layar dan aktivitas dari tujuan pembelajaran. Guru tetap memeriksa dan menyunting sebelum dipakai.'],
                    ['icon' => '🎯', 'title' => 'Tujuan pembelajaran per layar', 'text' => 'Setiap layar ditautkan ke tujuan pembelajaran dan kelas, sehingga materi mudah dicari dan dicocokkan dengan kurikulum.'],
                    ['icon' => '🪜', 'title' => 'Lima tahap yang jelas', 'text' => 'Rencana, rancang, tinjau, validasi, lalu ekspor. Materi tersimpan bertahap dan bisa diuji sebelum dibagikan.'],
                    ['icon' => '👥', 'title' => 'Telaah rekan', 'text' => 'Penelaah memberi komentar langsung pada layar. Riwayat versi menyimpan setiap perubahan.'],
                    ['icon' => '🖐', 'title' => 'Mode IFP', 'text' => 'Tombol dan panel membesar sehingga materi bisa disusun langsung di layar interaktif dengan jari atau pena.'],
                    ['icon' => '📦', 'title' => 'Ekspor .pluto', 'text' => 'Satu berkas berisi semua halaman dan aset, siap diputar di Pluto Player dan Pluto Kelas tanpa internet.'],
                    ['icon' => '🛒', 'title' => 'Kirim ke Marketplace', 'text' => 'Materi yang sudah disetujui bisa langsung dikirim ke Pluto Marketplace untuk dibagikan atau dijual.'],
                ],
                'body' => <<<'MD'
## Cara kerja

1. **Rencana.** Tentukan kelas, mata pelajaran, tujuan pembelajaran, dan sumber.
2. **Rancang.** Susun layar demi layar di editor, atau minta AI membuat draf awal.
3. **Tinjau.** Rekan guru atau penelaah memberi masukan langsung pada layar.
4. **Validasi.** Studio memeriksa kesiapan materi untuk dipakai offline dan di IFP.
5. **Ekspor.** Materi menjadi berkas **.pluto** yang bisa disalin lewat flashdisk atau dikirim ke Pluto Marketplace.

## Pluto Player

Pluto Player adalah pemutar Pluto Media yang berjalan di browser IFP. Buka sekali saat ada internet, lalu materi yang sudah diimpor bisa diputar **tanpa internet**. Satu IFP bisa dipakai banyak guru, dan pustaka bisa disaring menurut kelas, mata pelajaran, dan guru.
MD,
                'faqs' => [
                    ['q' => 'Apakah materi bisa dipakai tanpa internet?', 'a' => 'Bisa. Setelah diekspor menjadi berkas .pluto dan diimpor ke Pluto Player atau Pluto Kelas di IFP, materi diputar sepenuhnya tanpa internet.'],
                    ['q' => 'Apakah guru perlu keahlian desain?', 'a' => 'Tidak. Editor menyediakan komponen siap pakai dan AI dapat menyusun draf awal. Guru cukup menyesuaikan isi dengan kelasnya.'],
                    ['q' => 'Bagaimana materi sampai ke kelas?', 'a' => 'Ada tiga cara: salin berkas .pluto lewat flashdisk ke Pluto Player, unggah ke Pustaka Media Pluto Kelas, atau bagikan lewat Pluto Marketplace.'],
                ],
            ],
            [
                'slug' => 'pluto-kelas', 'name' => 'Pluto Kelas', 'icon' => '🖥️', 'color' => '#009DDC', 'sort' => 20,
                'tagline' => 'Jalankan pelajaran di layar interaktif, tetap berjalan saat internet putus',
                'summary' => 'Pluto Kelas membantu sekolah mengelola sesi kelas dari SD sampai SMK. Guru menyiapkan rencana sesi di web, menjalankan Pluto Media di IFP walaupun offline, mencatat kehadiran, hasil aktivitas, observasi, dan tindak lanjut. Data dikirim ke server dengan sinkronisasi yang aman diulang.',
                'app_url' => config('hub.kelas_url'), 'cta_label' => 'Buka Pluto Kelas',
                'audiences' => ['Operator sekolah', 'Kepala sekolah', 'Guru', 'SD', 'SMP', 'SMA', 'SMK'],
                'hero' => $img('kelas-ifp-mode-guru', 'Pluto Kelas di IFP: materi "Mengenal Pecahan" dengan panel mode guru untuk presensi'),
                'gallery' => [$img('kelas-dashboard-operator', 'Beranda operator sekolah: sesi tersinkron, kelengkapan data, dan sesi terjadwal')],
                'features' => [
                    ['icon' => '🗓️', 'title' => 'Rencana sesi', 'text' => 'Pilih kelas, mata pelajaran, dan Pluto Media. Aplikasi menandai materi yang cocok dengan jenjang dan kelas.'],
                    ['icon' => '📴', 'title' => 'Offline di IFP', 'text' => 'Aplikasi IFP tetap berjalan tanpa internet hingga 14 hari. Semua perubahan tersimpan di perangkat lebih dulu.'],
                    ['icon' => '🙋', 'title' => 'Mode kelas dan mode guru', 'text' => 'Siswa hanya melihat materi. Presensi, catatan, dan observasi terbuka di mode guru dengan PIN.'],
                    ['icon' => '✅', 'title' => 'Presensi dan hasil aktivitas', 'text' => 'Hadir, izin, sakit, alpa, hasil aktivitas kelas, observasi berrubrik, catatan, dan tindak lanjut.'],
                    ['icon' => '🔄', 'title' => 'Sinkronisasi aman', 'text' => 'Data hanya dihapus dari IFP setelah server mengonfirmasi. Kiriman ulang tidak pernah membuat data ganda.'],
                    ['icon' => '⚖️', 'title' => 'Konflik dan koreksi tercatat', 'text' => 'Bila data diubah di dua tempat, guru memilih nilai yang benar. Setiap koreksi wajib beralasan dan masuk riwayat.'],
                    ['icon' => '📊', 'title' => 'Laporan sekolah', 'text' => 'Rekap sesi, kehadiran, penggunaan media, dan kesulitan belajar, lengkap dengan peringatan bila ada IFP yang belum sinkron.'],
                    ['icon' => '📚', 'title' => 'Pustaka Media sekolah', 'text' => 'Unggah berkas .pluto dari Pluto Studio atau Pluto Marketplace, termasuk impor dari flashdisk.'],
                ],
                'body' => <<<'MD'
## Dirancang untuk kelas di Indonesia

- **Semua jenjang.** SD, SMP, SMA, dan SMK, termasuk mapel pilihan, mapel kejuruan per program keahlian, dan kelas XIII.
- **IFP bersama.** Satu layar dipakai bergantian. Guru masuk dengan PIN, dan guru berikutnya tidak melihat data guru sebelumnya.
- **Data siswa minimal.** Siswa dicatat dengan kode internal. Mode kelas tidak pernah menampilkan nama atau catatan pribadi.
MD,
                'faqs' => [
                    ['q' => 'Apa yang terjadi bila internet sekolah putus saat pelajaran?', 'a' => 'Pelajaran tetap berjalan. Presensi dan catatan tersimpan di IFP, lalu terkirim otomatis saat internet kembali.'],
                    ['q' => 'Bagaimana kalau IFP mati di tengah sesi?', 'a' => 'Nyalakan lagi, buka Pluto Kelas, ketik PIN, lalu tekan **Lanjutkan**. Data yang sudah dicatat tidak hilang.'],
                    ['q' => 'Dari mana materinya?', 'a' => 'Dari Pluto Studio (materi buatan guru sendiri) atau Pluto Marketplace (materi berlisensi), dalam format .pluto.'],
                ],
            ],
            [
                'slug' => 'pluto-marketplace', 'name' => 'Pluto Marketplace', 'icon' => '🛒', 'color' => '#D68910', 'sort' => 30,
                'tagline' => 'Materi interaktif karya guru Indonesia, dengan lisensi yang jelas',
                'summary' => 'Pluto Marketplace adalah tempat guru membagikan atau menjual Pluto Media hasil Pluto Studio, dan tempat guru, sekolah, serta pembeli individu mencari, mencoba, membeli lisensi, lalu mengunduh berkas .pluto untuk dipakai di kelas.',
                'app_url' => config('hub.marketplace_url'), 'cta_label' => 'Jelajahi katalog',
                'audiences' => ['Guru kreator', 'Sekolah', 'Pembeli individu', 'Kurator'],
                'hero' => $img('marketplace-beranda', 'Halaman depan Pluto Marketplace'),
                'gallery' => [],
                'features' => [
                    ['icon' => '🔎', 'title' => 'Katalog per jenjang', 'text' => 'Cari materi menurut jenjang, kelas, mata pelajaran, dan topik.'],
                    ['icon' => '▶️', 'title' => 'Coba sebelum membeli', 'text' => 'Pratinjau materi langsung di browser sebelum memutuskan.'],
                    ['icon' => '🛡️', 'title' => 'Dikurasi sebelum tayang', 'text' => 'Kurator memeriksa setiap karya sebelum tampil di katalog.'],
                    ['icon' => '🏫', 'title' => 'Lisensi sekolah', 'text' => 'Satu lisensi sekolah untuk semua IFP di sekolah tersebut.'],
                    ['icon' => '🔏', 'title' => 'Lisensi bertanda tangan digital', 'text' => 'Setiap pembelian disertai berkas lisensi bertanda tangan yang bisa diperiksa keasliannya.'],
                    ['icon' => '💸', 'title' => 'Guru kreator', 'text' => 'Guru bisa membagikan karya gratis atau menjualnya, dan memantau status kurasi dari Pluto Studio.'],
                ],
                'body' => <<<'MD'
## Untuk guru kreator

Hubungkan akun Pluto Studio dengan Marketplace sekali saja. Setelah itu, materi yang sudah disetujui di Studio bisa dikirim dengan satu tombol **Kirim ke Marketplace** dan langsung masuk sebagai draf karya. Versi baru dari Studio menjadi versi baru karya yang sama.

## Untuk sekolah

Beli lisensi sekolah, unduh berkas .pluto dari **Pustaka**, lalu unggah ke Pustaka Media Pluto Kelas atau impor ke Pluto Player di setiap IFP.
MD,
                'faqs' => [
                    ['q' => 'Apa beda lisensi individu dan lisensi sekolah?', 'a' => 'Lisensi individu untuk satu guru. Lisensi sekolah berlaku untuk semua IFP di sekolah pemilik lisensi.'],
                    ['q' => 'Apakah materi yang dibeli bisa dipakai offline?', 'a' => 'Bisa. Berkas .pluto yang diunduh diputar di Pluto Player atau Pluto Kelas tanpa internet.'],
                ],
            ],
            [
                'slug' => 'pluto-bimbel', 'name' => 'Pluto Bimbel', 'icon' => '📘', 'color' => '#6D4BD1', 'sort' => 40,
                'tagline' => 'Bank soal berlevel Bloom, latihan, dan pemantauan orang tua',
                'summary' => 'Pluto Bimbel adalah aplikasi bimbingan belajar untuk guru les, siswa SD sampai SMA, dan orang tua atau wali. Guru memilih soal dari bank soal per topik dan level Bloom, siswa berlatih dengan pembahasan langkah demi langkah, dan orang tua memantau perkembangan anak.',
                'app_url' => config('hub.bimbel_url'), 'cta_label' => 'Buka Pluto Bimbel',
                'audiences' => ['Guru les', 'Siswa', 'Orang tua / wali', 'Editor soal', 'Admin sekolah'],
                'hero' => $img('bimbel-dashboard-guru', 'Dashboard guru Pluto Bimbel: siswa aktif, rata-rata nilai, dan topik paling lemah'),
                'gallery' => [
                    $img('bimbel-pilih-soal', 'Guru memilih soal Kerucut dari bank soal per level Bloom, lalu menyimpannya sebagai set soal'),
                    $img('bimbel-mode-belajar', 'Siswa mengerjakan soal dalam mode belajar dengan pembahasan langsung'),
                    $img('bimbel-dashboard-wali', 'Dashboard orang tua: tugas, nilai, waktu belajar, dan peta penguasaan anak'),
                ],
                'features' => [
                    ['icon' => '🗂️', 'title' => 'Bank soal per topik', 'text' => 'Soal per kelas, mata pelajaran, dan topik, dengan kunci jawaban, pembahasan langkah demi langkah, dan gambar.'],
                    ['icon' => '🧠', 'title' => 'Taksonomi Bloom C1–C6', 'text' => 'Setiap soal ditandai levelnya, dari mengingat sampai mencipta, sehingga set soal seimbang antara LOTS dan HOTS.'],
                    ['icon' => '🎲', 'title' => 'Pilih atau acak soal', 'text' => 'Saring stok per topik dan level, lalu centang soal atau ambil acak, misalnya 20 dari 50 soal.'],
                    ['icon' => '📈', 'title' => 'Penugasan dan analitik', 'text' => 'Mode belajar atau simulasi, tenggat, sebaran nilai, dan persentase benar per butir.'],
                    ['icon' => '🎯', 'title' => 'Latihan mandiri dan TKA', 'text' => 'Latihan mandiri, paket TKA/UN, dan rencana belajar untuk siswa.'],
                    ['icon' => '👪', 'title' => 'Pemantauan orang tua', 'text' => 'Orang tua melihat tugas, nilai, waktu belajar, dan penguasaan materi anak.'],
                    ['icon' => '📚', 'title' => 'Perpustakaan PDF', 'text' => 'Buku referensi yang bisa diunduh peserta.'],
                    ['icon' => '🧾', 'title' => 'Les dan membership', 'text' => 'Penawaran les, membership, dan pencairan pendapatan guru les.'],
                ],
                'body' => null,
                'faqs' => [
                    ['q' => 'Untuk jenjang apa saja?', 'a' => 'SD, SMP, dan SMA, termasuk paket latihan TKA/UN.'],
                    ['q' => 'Apakah soal ditelaah?', 'a' => 'Ya. Soal dibuat editor lalu ditelaah sebelum terbit di bank soal.'],
                ],
            ],
            [
                'slug' => 'pluto-media', 'name' => 'Pluto Media (.pluto)', 'kind' => 'format', 'icon' => '📦', 'color' => '#D9483B', 'sort' => 50,
                'tagline' => 'Satu format materi untuk seluruh ekosistem',
                'summary' => 'Pluto Media adalah format berkas .pluto: satu paket berisi halaman interaktif, aset, tujuan pembelajaran, dan cakupan kelas. Berkas yang sama dibuat di Pluto Studio, dibagikan di Pluto Marketplace, dan diputar di Pluto Player serta Pluto Kelas, tanpa internet.',
                'app_url' => config('hub.player_url'), 'cta_label' => 'Buka Pluto Player',
                'audiences' => ['Guru', 'Sekolah', 'Pengembang konten'],
                'hero' => $img('pluto-player', 'Pluto Player: pustaka materi .pluto di perangkat'),
                'gallery' => [],
                'features' => [
                    ['icon' => '🗃️', 'title' => 'Semua dalam satu berkas', 'text' => 'Halaman, gambar, audio, video, dan aktivitas dikemas menjadi satu berkas .pluto.'],
                    ['icon' => '🎯', 'title' => 'Membawa tujuan pembelajaran', 'text' => 'Tujuan pembelajaran, jenjang, kelas, dan mata pelajaran ikut tercatat di dalam paket.'],
                    ['icon' => '📴', 'title' => 'Diputar tanpa internet', 'text' => 'Bisa disalin lewat flashdisk dan diputar sepenuhnya offline.'],
                    ['icon' => '🔐', 'title' => 'Isi diverifikasi', 'text' => 'Manifest dan hash diperiksa saat diimpor, sehingga paket yang rusak atau diubah ditolak.'],
                    ['icon' => '🏷️', 'title' => 'Berversi', 'text' => 'Setiap materi punya pengenal tetap. Versi baru tidak mengubah catatan sesi yang memakai versi lama.'],
                    ['icon' => '🔁', 'title' => 'Satu pengenal di semua produk', 'text' => 'Materi yang sama dikenali sebagai materi yang sama di Studio, Marketplace, dan Kelas.'],
                ],
                'body' => <<<'MD'
## Perjalanan sebuah berkas .pluto

| Tahap | Produk | Yang terjadi |
|---|---|---|
| Dibuat | Pluto Studio | Guru menyusun, menelaah, lalu mengekspor materi |
| Dibagikan | Pluto Marketplace | Materi dikurasi, lalu dibagikan atau dijual dengan lisensi |
| Dipakai | Pluto Kelas dan Pluto Player | Materi diputar di IFP, juga saat offline |
| Dipantau | Pluto Edukasi | Pemakaian tercatat sebagai data agregat untuk sekolah dan program |
MD,
                'faqs' => [
                    ['q' => 'Aplikasi apa yang bisa membuka berkas .pluto?', 'a' => 'Pluto Player (di browser, termasuk IFP) dan aplikasi IFP Pluto Kelas.'],
                    ['q' => 'Bisakah berkas .pluto disunting ulang?', 'a' => 'Penyuntingan dilakukan di proyek Pluto Studio asalnya, lalu diekspor sebagai versi baru.'],
                ],
            ],
        ];

        foreach ($products as $p) {
            $hero = $p['hero'];
            $gallery = array_values(array_filter(array_map(fn ($m) => $m?->id, $p['gallery'])));
            unset($p['hero'], $p['gallery']);
            CmsProduct::create($p + ['kind' => 'aplikasi', 'hero_media_id' => $hero?->id, 'gallery' => $gallery, 'status' => 'terbit', 'published_at' => now()]);
        }

        CmsPost::create(['kind' => 'halaman', 'slug' => 'tentang', 'title' => 'Tentang Pluto Edukasi', 'in_menu' => true, 'status' => 'terbit', 'published_at' => now(),
            'excerpt' => 'Pluto Edukasi adalah ekosistem perangkat lunak pembelajaran digital untuk sekolah Indonesia.',
            'body' => <<<'MD'
**PLUTO** adalah singkatan dari **P**erangkat **LU**nak **T**utorial **O**nline.

Pluto Edukasi menyatukan beberapa produk yang saling tersambung:

- **Pluto Studio** untuk menyusun materi interaktif.
- **Pluto Marketplace** untuk membagikan dan mendapatkan materi berlisensi.
- **Pluto Kelas** untuk menjalankan pelajaran di layar interaktif kelas, juga saat offline.
- **Pluto Bimbel** untuk bank soal, latihan, dan bimbingan belajar.
- **Pluto Media (.pluto)**, format materi yang dipakai bersama oleh semua produk.

Di balik layar, Pluto Edukasi juga menjadi pusat program pelatihan guru, data sekolah, langganan layanan, dan Government Portal untuk dinas pendidikan dan pemerintah daerah.
MD]);

        CmsPost::create(['kind' => 'halaman', 'slug' => 'kebijakan-privasi', 'title' => 'Kebijakan privasi', 'in_menu' => true, 'status' => 'draf',
            'excerpt' => 'Cara Pluto Edukasi mengumpulkan, memakai, dan melindungi data pribadi.',
            'body' => <<<'MD'
> **Draf.** Tinjau dan lengkapi bersama penasihat hukum (UU No. 27/2022 tentang Pelindungan Data Pribadi) sebelum diterbitkan.

## Data yang kami kumpulkan

- Data akun: nama, email, sekolah atau instansi, dan peran.
- Data pelatihan: pendaftaran, kehadiran, nilai, dan sertifikat workshop.
- Data pemakaian aplikasi dalam bentuk catatan aktivitas.
- Pesan yang dikirim lewat formulir kontak.

## Untuk apa data dipakai

- Menyelenggarakan layanan dan program pelatihan.
- Memberikan dukungan teknis.
- Menyusun laporan agregat untuk sekolah dan instansi sesuai perjanjian berbagi data.

## Hak Anda

Anda dapat meminta akses, koreksi, atau penghapusan data pribadi Anda lewat halaman **Kontak**.
MD]);
    }

    private function media(string $key, string $alt): ?CmsMedia
    {
        $src = database_path('seeders/cms-assets/'.$key.'.jpg');
        if (! is_file($src)) {
            return null;
        }
        $path = 'cms/awal/'.$key.'.jpg';
        if ($m = CmsMedia::where('disk_path', $path)->first()) {
            return $m;
        }
        Storage::disk('local')->put($path, file_get_contents($src));
        [$w, $h] = getimagesize($src);
        return CmsMedia::create(['disk_path' => $path, 'original_name' => $key.'.jpg', 'mime' => 'image/jpeg', 'size' => filesize($src), 'width' => $w, 'height' => $h, 'alt' => $alt]);
    }
}
