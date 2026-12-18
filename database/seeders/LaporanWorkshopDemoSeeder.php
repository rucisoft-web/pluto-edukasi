<?php

namespace Database\Seeders;

use App\Models\CmsMedia;
use App\Models\CmsPost;
use App\Models\User;
use App\Models\Workshop;
use App\Services\WorkshopReport;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * Data demo v1.2: laporan kegiatan workshop dengan galeri foto, dan berita umum bergaleri.
 * Aman dijalankan ulang (yang sudah ada dilewati). Untuk instalasi v1.1 yang sudah berisi data demo:
 *   php artisan db:seed --class=LaporanWorkshopDemoSeeder --force
 * Foto berupa ilustrasi (bertanda "Ilustrasi data demo"), bukan foto kegiatan asli.
 */
class LaporanWorkshopDemoSeeder extends Seeder
{
    /** Adegan foto: [berkas, keterangan (pakai {tempat}, {wilayah}, {n})] */
    private const SCENES = [
        'pembukaan' => 'Pembukaan workshop di {tempat}. Perwakilan dinas pendidikan menyampaikan arah program pembelajaran digital {wilayah}.',
        'presensi' => 'Peserta memindai QR sesi untuk presensi. Kehadiran langsung tercatat per JP di Pluto Edukasi.',
        'studio' => 'Sesi Pluto Studio: guru menyusun materi interaktif dari tujuan pembelajaran masing-masing.',
        'ifp' => 'Praktik di layar interaktif (IFP): narasumber memperagakan kuis langsung dengan Pluto Player.',
        'diskusi' => 'Diskusi kelompok per jenjang untuk menyusun rencana pemakaian materi di kelas.',
        'microteaching' => 'Microteaching: peserta mengajar 10 menit, rekan menilai dengan rubrik tujuan, interaksi, dan asesmen.',
        'sertifikat' => 'Penyerahan sertifikat kepada peserta terbaik. Sertifikat dapat diverifikasi lewat kode QR.',
        'foto-bersama' => 'Foto bersama {n} guru peserta pada hari terakhir.',
    ];

    private const ORDER = [
        ['pembukaan', 'presensi', 'studio', 'ifp', 'diskusi', 'microteaching', 'sertifikat', 'foto-bersama'],
        ['pembukaan', 'studio', 'ifp', 'microteaching', 'foto-bersama', 'sertifikat'],
        ['foto-bersama', 'pembukaan', 'presensi', 'studio', 'diskusi', 'ifp', 'microteaching'],
        ['pembukaan', 'ifp', 'studio', 'diskusi', 'sertifikat', 'foto-bersama'],
    ];

    private const QUOTES = [
        ['Selama ini saya membuat slide biasa. Sekarang kuisnya bisa langsung dijawab murid di layar, dan saya bisa lihat siapa yang belum paham.', 'guru kelas 5 SD'],
        ['Yang paling membantu adalah praktik saat internet mati. Ternyata materi tetap jalan di IFP sekolah kami.', 'guru IPA SMP'],
        ['Microteaching membuat saya berani mencoba. Masukan dari rekan sangat konkret.', 'guru Bahasa Indonesia SD'],
        ['Kami pulang membawa tiga materi siap pakai untuk semester depan.', 'guru Matematika SMP'],
        ['Rubrik penilaian di Pluto Kelas memudahkan saya menilai praktik murid tanpa kertas.', 'guru kelas 4 SD'],
    ];

    private ?int $author = null;

    public function run(): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasColumn('cms_posts', 'gallery')) {
            $this->command?->warn('Jalankan php artisan migrate --force lebih dulu.');
            return;
        }
        $this->author = User::where('email', 'konten@pluto-demo.id')->value('id');

        // Rencana: KBB 01–07 terbit, 08 belum dilaporkan, 09 draf; JKU 01–04 terbit, 05 belum; BKL 01–04 terbit, 05 terjadwal.
        $plan = [
            'KBB26-01' => 'terbit', 'KBB26-02' => 'terbit', 'KBB26-03' => 'terbit', 'KBB26-04' => 'terbit', 'KBB26-05' => 'terbit', 'KBB26-06' => 'terbit', 'KBB26-07' => 'terbit', 'KBB26-09' => 'draf',
            'JKU26-01' => 'terbit', 'JKU26-02' => 'terbit', 'JKU26-03' => 'terbit', 'JKU26-04' => 'terbit',
            'BKL26-01' => 'terbit', 'BKL26-02' => 'terbit', 'BKL26-03' => 'terbit', 'BKL26-04' => 'terbit', 'BKL26-05' => 'terjadwal',
        ];
        $i = 0;
        foreach ($plan as $code => $mode) {
            $w = Workshop::with('region.parent', 'organizer')->where('code', $code)->first();
            if ($w) {
                $this->report($w, $mode, $i++);
            }
        }
        $this->generalNews();
    }

    private function report(Workshop $w, string $mode, int $i): void
    {
        $draft = WorkshopReport::draft($w);
        if (CmsPost::where('kind', 'berita')->where('slug', $draft['slug'])->exists()) {
            return;
        }
        $set = str_starts_with($w->code, 'JKU') ? 'jku' : (str_starts_with($w->code, 'BKL') ? 'bkl' : 'kbb');
        $variant = $set === 'kbb' && $i % 2 ? '-2' : '';
        $sum = WorkshopReport::summary($w);
        $st = WorkshopReport::stats($w);
        $where = $w->venue_name ?: 'lokasi workshop';
        $area = $w->region?->parent?->name ?? 'daerah';
        $gallery = [];
        foreach (self::ORDER[$i % count(self::ORDER)] as $scene) {
            $m = $this->media("$set-$scene$variant", $this->altFor($scene, $area));
            if ($m) {
                $gallery[] = ['id' => $m->id, 'caption' => strtr(self::SCENES[$scene], ['{tempat}' => $where, '{wilayah}' => $area, '{n}' => $st['peserta'] ?: 'para'])];
            }
        }
        [$q1, $who1] = self::QUOTES[$i % count(self::QUOTES)];
        [$q2, $who2] = self::QUOTES[($i + 2) % count(self::QUOTES)];
        $kec = $w->region?->name ?? '';
        $body = str_replace(
            ["## Cerita dari peserta\n\n> (kutipan peserta)", "## Tindak lanjut\n\n(rencana pendampingan di sekolah)"],
            ["## Cerita dari peserta\n\n> \"$q1\"\n> — peserta, $who1\n\n> \"$q2\"\n> — peserta, $who2",
                "## Tindak lanjut\n\nSelama {$w->mentoring_months} bulan ke depan, tim pendamping Pluto Edukasi mengunjungi sekolah peserta di Kecamatan $kec untuk memastikan materi dipakai di kelas. Pemakaian IFP dan Pluto Kelas dipantau lewat dashboard dan dilaporkan ke dinas pendidikan setiap bulan.\n\nLihat juga foto-foto kegiatan di bawah ini."],
            $draft['body']);
        $end = $w->end_at->copy()->setTimezone($w->timezone ?: config('app.timezone'));
        $published = match ($mode) {
            'terjadwal' => now()->addDays(2)->setTime(9, 0),
            'draf' => null,
            default => min($end->copy()->addDays(3)->setTime(10, 0), now()->subHour()),
        };
        CmsPost::create([
            'kind' => 'berita', 'slug' => $draft['slug'], 'title' => $draft['title'], 'excerpt' => $draft['excerpt'], 'body' => $body,
            'cover_media_id' => collect($gallery)->last()['id'] ?? null, 'gallery' => $gallery, 'workshop_id' => $w->id, 'show_stats' => true,
            'status' => $mode === 'draf' ? 'draf' : 'terbit', 'published_at' => $published,
            'author_id' => $this->author, 'updated_by' => $this->author,
            'seo_description' => \Illuminate\Support\Str::limit($draft['excerpt'], 190, '…'),
        ]);
    }

    /** Berita umum (bukan laporan workshop) yang juga memakai galeri foto. */
    private function generalNews(): void
    {
        $kick = CmsPost::where('kind', 'berita')->where('slug', 'pelatihan-guru-pluto-kabupaten-bandung-dimulai')->first();
        if ($kick && ! $kick->gallery) {
            $g = [];
            foreach ([['kbb-pembukaan', 'Pembukaan rangkaian pelatihan guru Kabupaten Bandung di Soreang.'], ['kbb-studio', 'Guru angkatan pertama langsung praktik membuat materi di Pluto Studio.'],
                ['kbb-ifp', 'Praktik layar interaktif menjadi sesi yang paling ditunggu peserta.']] as [$k, $c]) {
                if ($m = $this->media($k, $this->altFor(explode('-', $k, 2)[1], 'Kabupaten Bandung'))) {
                    $g[] = ['id' => $m->id, 'caption' => $c];
                }
            }
            $kick->update(['gallery' => $g, 'cover_media_id' => $kick->cover_media_id ?? ($g[0]['id'] ?? null)]);
        }
        if (! CmsPost::where('kind', 'berita')->where('slug', 'temu-guru-penggerak-pluto-2026')->exists()) {
            $g = [];
            foreach ([['umum-pembukaan', 'Pembukaan Temu Guru Penggerak Pluto 2026.'], ['umum-ifp', 'Demo kuis langsung di layar interaktif oleh guru dari tiga daerah pilot.'],
                ['umum-diskusi', 'Berbagi praktik baik antar-guru dari Kabupaten Bandung, Jakarta Utara, dan Bengkulu.'], ['umum-microteaching', 'Kelas contoh: guru memperagakan pembelajaran dengan Pluto Kelas.'],
                ['umum-sertifikat', 'Penghargaan untuk guru dengan materi paling banyak dipakai di Pluto Marketplace.'], ['umum-foto-bersama', 'Foto bersama peserta dan panitia.']] as [$k, $c]) {
                if ($m = $this->media($k, $this->altFor(explode('-', $k, 2)[1], 'Pluto Edukasi'))) {
                    $g[] = ['id' => $m->id, 'caption' => $c];
                }
            }
            CmsPost::create(['kind' => 'berita', 'slug' => 'temu-guru-penggerak-pluto-2026', 'title' => 'Temu Guru Penggerak Pluto 2026: berbagi praktik baik dari tiga daerah pilot',
                'excerpt' => 'Seratus guru dari Kabupaten Bandung, Jakarta Utara, dan Provinsi Bengkulu berkumpul untuk saling berbagi materi dan cara mengajar dengan Pluto.',
                'body' => "Temu Guru Penggerak Pluto mempertemukan guru-guru yang materinya paling banyak dipakai di kelas selama semester ganjil 2026/2027.\n\n## Agenda\n\n- Pameran materi interaktif karya guru\n- Kelas contoh dengan Pluto Kelas dan IFP\n- Diskusi tindak lanjut bersama dinas pendidikan\n\nSeluruh materi yang dipamerkan dapat diperoleh di [Pluto Marketplace](/produk/pluto-marketplace).",
                'cover_media_id' => $g[0]['id'] ?? null, 'gallery' => $g, 'status' => 'terbit', 'published_at' => now()->subDays(2)->setTime(14, 0),
                'product_id' => \App\Models\CmsProduct::where('slug', 'pluto-marketplace')->value('id'), 'author_id' => $this->author, 'updated_by' => $this->author]);
        }
    }

    private function altFor(string $scene, string $area): string
    {
        $base = ['pembukaan' => 'Pembukaan workshop guru', 'presensi' => 'Meja presensi QR', 'studio' => 'Guru membuat materi di laptop', 'ifp' => 'Narasumber di depan layar interaktif',
            'diskusi' => 'Diskusi kelompok guru', 'microteaching' => 'Sesi microteaching', 'sertifikat' => 'Penyerahan sertifikat', 'foto-bersama' => 'Foto bersama peserta'][$scene] ?? 'Kegiatan workshop';
        return $base.', '.$area.' (ilustrasi demo)';
    }

    private function media(string $key, string $alt): ?CmsMedia
    {
        $src = database_path('seeders/cms-assets/kegiatan/'.$key.'.jpg');
        if (! is_file($src)) {
            return null;
        }
        $path = 'cms/kegiatan/'.$key.'.jpg';
        if ($m = CmsMedia::where('disk_path', $path)->first()) {
            return $m;
        }
        Storage::disk('local')->put($path, file_get_contents($src));
        [$w, $h] = getimagesize($src);
        return CmsMedia::create(['disk_path' => $path, 'original_name' => 'foto-kegiatan-'.$key.'.jpg', 'mime' => 'image/jpeg', 'size' => filesize($src),
            'width' => $w, 'height' => $h, 'alt' => $alt, 'uploaded_by' => $this->author]);
    }
}
