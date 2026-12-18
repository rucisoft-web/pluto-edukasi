<?php

namespace Database\Seeders;

use App\Models\Alert;
use App\Models\ApiToken;
use App\Models\Assessment;
use App\Models\Certificate;
use App\Models\DataSharingAgreement;
use App\Models\FollowUpTask;
use App\Models\GovernmentAccessScope;
use App\Models\GovernmentAssignment;
use App\Models\IdentityConflict;
use App\Models\Instructor;
use App\Models\KpiDefinition;
use App\Models\KpiTarget;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\Organization;
use App\Models\PlayerDevice;
use App\Models\PracticeTask;
use App\Models\Program;
use App\Models\Region;
use App\Models\Room;
use App\Models\RoomAllocation;
use App\Models\School;
use App\Models\SchoolDevice;
use App\Models\SchoolRequest;
use App\Models\SupportTicket;
use App\Models\TaskLog;
use App\Models\TeacherProfile;
use App\Models\TeacherSchoolHistory;
use App\Models\TicketMessage;
use App\Models\User;
use App\Models\Workshop;
use App\Models\WorkshopAttendance;
use App\Models\WorkshopCost;
use App\Models\WorkshopParticipant;
use App\Models\WorkshopSession;
use App\Models\WorkshopStatusLog;
use App\Models\WorkshopSurvey;
use App\Services\Billing;
use App\Services\Crm;
use App\Services\Memberships;
use App\Support\Totp;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Data demo pilot Kabupaten Bandung (31 kecamatan), terhubung dengan sekolah & guru demo ekosistem Pluto
 * (Studio, Kelas, Marketplace), ditambah pilot Kota Administrasi Jakarta Utara dan Provinsi Bengkulu (DemoPilotRegions). Semua NPSN berawalan 9 dan ditandai is_demo. Kata sandi: PlutoDemo2026.
 */
class DemoSeeder extends Seeder
{
    use DemoPilotRegions;

    private string $pw;
    private CarbonImmutable $today;
    private const TZ = 'Asia/Jakarta';

    /** [nama, kode, lat, lng] — kode mengikuti pola Kemendagri 32.04.xx (data demo). */
    private const KECAMATAN = [
        ['Soreang', '01', -7.0330, 107.5180], ['Arjasari', '02', -7.0670, 107.6330], ['Baleendah', '03', -7.0000, 107.6270], ['Banjaran', '04', -7.0500, 107.5900],
        ['Bojongsoang', '05', -6.9800, 107.6400], ['Cangkuang', '06', -7.0600, 107.5500], ['Cicalengka', '07', -6.9800, 107.8400], ['Cikancung', '08', -7.0000, 107.8100],
        ['Cilengkrang', '09', -6.9000, 107.7200], ['Cileunyi', '10', -6.9400, 107.7400], ['Cimaung', '11', -7.1000, 107.5700], ['Cimenyan', '12', -6.8700, 107.6700],
        ['Ciparay', '13', -7.0400, 107.7100], ['Ciwidey', '14', -7.1000, 107.4400], ['Dayeuhkolot', '15', -6.9900, 107.6200], ['Ibun', '16', -7.1000, 107.7600],
        ['Katapang', '17', -6.9900, 107.5500], ['Kertasari', '18', -7.2000, 107.6800], ['Kutawaringin', '19', -6.9900, 107.5000], ['Majalaya', '20', -7.0500, 107.7500],
        ['Margaasih', '21', -6.9500, 107.5500], ['Margahayu', '22', -6.9600, 107.5800], ['Nagreg', '23', -7.0200, 107.8900], ['Pacet', '24', -7.1100, 107.7300],
        ['Pameungpeuk', '25', -7.0200, 107.6000], ['Pangalengan', '26', -7.1700, 107.5700], ['Paseh', '27', -7.0200, 107.7800], ['Pasirjambu', '28', -7.1000, 107.4800],
        ['Rancabali', '29', -7.1500, 107.3800], ['Rancaekek', '30', -6.9600, 107.7700], ['Solokanjeruk', '31', -7.0100, 107.7300],
    ];

    private const FIRST = ['Asep', 'Dadang', 'Euis', 'Neneng', 'Ujang', 'Yayan', 'Iis', 'Tati', 'Cecep', 'Dedi', 'Rini', 'Siti', 'Agus', 'Wawan', 'Lilis', 'Nining', 'Yanti', 'Hendra',
        'Rizki', 'Fitri', 'Dewi', 'Sri', 'Budi', 'Rahmat', 'Teti', 'Elis', 'Ikhsan', 'Nurul', 'Ayu', 'Dian', 'Gilang', 'Intan', 'Jajang', 'Kokom', 'Lina', 'Maman', 'Nandang', 'Opik',
        'Popon', 'Rudi', 'Sandi', 'Tini', 'Ucu', 'Wulan', 'Yusuf', 'Zaenal', 'Ratna', 'Heni', 'Mega', 'Ade'];
    private const LAST = ['Suryana', 'Hidayat', 'Kurniawan', 'Rahmawati', 'Permana', 'Saputra', 'Nurhayati', 'Setiawan', 'Gunawan', 'Komalasari', 'Sutisna', 'Mulyana', 'Hermawan',
        'Wahyudi', 'Sumarni', 'Ramdani', 'Firmansyah', 'Lestari', 'Maulana', 'Fauziah', 'Sopandi', 'Juhana', 'Sukmawati', 'Rosita', 'Supriatna', 'Anggraeni', 'Kusnadi', 'Purnama'];
    private const SCHOOL_NAMES = ['sd' => ['SD Negeri %s 1', 'SD Negeri %s 2', 'SD Negeri %s 3'], 'smp' => ['SMP Negeri 1 %s', 'SMP PGRI %s'], 'sma' => ['SMA Negeri 1 %s'], 'smk' => ['SMK Negeri 1 %s'], 'paud' => ['TK Pertiwi %s']];
    private const SUBJECTS = ['Matematika', 'Bahasa Indonesia', 'IPAS', 'Pendidikan Pancasila', 'Bahasa Inggris', 'Seni Budaya', 'PJOK', 'Bahasa Sunda', 'Informatika'];

    private array $teachers = [];
    private array $ifpDevices = [];
    private array $otherDevices = [];
    private User $admin;
    private User $program;
    private User $finance;

    public function run(): void
    {
        mt_srand(2026);
        $this->pw = Hash::make(config('hub.demo_password', 'PlutoDemo2026'));
        $this->today = CarbonImmutable::now(self::TZ)->startOfDay();
        $ptsen = Organization::where('type', 'pt_sen')->firstOrFail();

        [$jabar, $kab, $kota, $kecs] = $this->regions();
        $orgs = $this->organizations($jabar, $kab, $kota);
        $this->internalUsers($ptsen);
        $schools = $this->schools($kab, $kota, $kecs);
        $this->ecosystemTeachers($schools['eco']);
        $this->localTeachers($schools['kab']);
        $this->devices($schools);
        $program = $this->programAndWorkshops($orgs, $kab, $kecs);
        $contract = $this->contracts($orgs, $program, $schools);
        $this->pilots();
        $this->activity($program);
        $this->government($orgs, $jabar, $kab, $kecs, $schools, $program);
        $this->integrationTokens();
        $this->crm($program, $schools);
        $this->misc($schools, $kecs);
        $this->cmsDemo();
        $this->call(LaporanWorkshopDemoSeeder::class); // v1.2: laporan kegiatan workshop + galeri foto

        // Alert otomatis dari data demo (CRM-01) dan snapshot KPI awal
        app(Crm::class)->evaluate();
        foreach (Program::orderBy('id')->get() as $p) {
            $an = new \App\Services\Analytics(\App\Services\Scope::for($this->admin), $p);
            $an->persist($an->kpis(true), now(self::TZ)->format('Y-m'));
        }
    }

    // ── Situs publik: contoh berita dan pesan masuk ─────────────────────
    private function cmsDemo(): void
    {
        $prod = \App\Models\CmsProduct::pluck('id', 'slug');
        $konten = User::where('email', 'konten@pluto-demo.id')->first();
        $news = [
            ['pelatihan-guru-pluto-kabupaten-bandung-dimulai', 'Pelatihan Guru Pluto Kabupaten Bandung 2026/2027 dimulai di 31 kecamatan', null, 40,
                'Angkatan pertama pelatihan guru di Kecamatan Soreang membuka rangkaian workshop yang akan menjangkau seluruh kecamatan di Kabupaten Bandung.',
                "Pelatihan dibagi per kecamatan agar guru tidak perlu menempuh perjalanan jauh. Setiap angkatan mengikuti **32 JP** yang mencakup penyusunan materi di Pluto Studio, praktik di layar interaktif (IFP), dan rencana tindak lanjut di sekolah.\n\n## Yang dipelajari guru\n\n- Menyusun Pluto Media dari tujuan pembelajaran\n- Menjalankan sesi kelas di IFP, juga saat internet putus\n- Microteaching dan umpan balik rekan\n\nGuru yang memenuhi syarat kelulusan menerima sertifikat yang dapat diverifikasi di halaman [Verifikasi sertifikat](/verifikasi)."],
            ['studio-kirim-langsung-ke-marketplace', 'Pluto Studio kini bisa mengirim materi langsung ke Pluto Marketplace', 'pluto-studio', 12,
                'Guru tidak perlu lagi mengunduh dan mengunggah ulang berkas .pluto untuk membagikan karyanya.',
                "Mulai Pluto Studio versi 1.1, guru cukup menghubungkan akun Studio dengan Pluto Marketplace sekali saja. Setelah itu, materi yang sudah disetujui bisa dikirim dengan tombol **Kirim ke Marketplace**.\n\nMateri masuk sebagai draf di **Karya saya**, lalu melewati kurasi sebelum tayang di katalog. Versi baru dari Studio otomatis menjadi versi baru karya yang sama."],
            ['bimbel-bank-soal-bloom', 'Pluto Bimbel hadir dengan bank soal berlevel Bloom C1–C6', 'pluto-bimbel', 5,
                'Guru les dapat memilih atau mengacak soal per topik dan level berpikir, lengkap dengan pembahasan langkah demi langkah.',
                "Setiap soal di bank Pluto Bimbel ditandai level taksonomi Bloom, dari **C1 mengingat** sampai **C6 mencipta**. Guru dapat menyusun set soal yang seimbang antara soal LOTS dan HOTS.\n\nOrang tua juga dapat memantau tugas, nilai, dan waktu belajar anak dari dashboard wali."],
        ];
        foreach ($news as [$slug, $title, $p, $daysAgo, $excerpt, $body]) {
            \App\Models\CmsPost::create(['kind' => 'berita', 'slug' => $slug, 'title' => $title, 'excerpt' => $excerpt, 'body' => $body, 'product_id' => $p ? ($prod[$p] ?? null) : null,
                'status' => 'terbit', 'published_at' => $this->today->subDays($daysAgo)->setTime(9, 0), 'author_id' => $konten?->id, 'updated_by' => $konten?->id]);
        }
        \App\Models\CmsPost::create(['kind' => 'berita', 'slug' => 'peluncuran-situs-pluto-edukasi', 'title' => 'Situs baru Pluto Edukasi', 'excerpt' => 'Satu pintu untuk informasi seluruh produk Pluto.',
            'body' => 'Draf pengumuman peluncuran situs.', 'status' => 'draf', 'author_id' => $konten?->id, 'updated_by' => $konten?->id]);
        foreach ([
            ['Ibu Wulan Sari', 'wulan.sari@contoh.sch.id', 'SD Negeri Cileunyi 2', 'kepala_sekolah', 'pluto-kelas', 'Kami punya 4 IFP dan ingin mencoba Pluto Kelas untuk kelas 4–6. Apakah ada pendampingan untuk operator sekolah?', 'baru', 1],
            ['Bapak Hendra', 'hendra@contoh.go.id', 'Disdik Kab. Garut', 'dinas', null, 'Mohon informasi program pelatihan guru seperti di Kabupaten Bandung untuk tahun anggaran 2027.', 'diproses', 3],
            ['Andini Putri', 'andini.putri@contoh.id', null, 'guru', 'pluto-marketplace', 'Bagaimana cara menjual materi saya di Marketplace? Saya sudah membuat 5 materi di Studio.', 'selesai', 9],
        ] as [$n, $e, $inst, $role, $p, $msg, $st, $d]) {
            \App\Models\CmsInquiry::create(['name' => $n, 'email' => $e, 'institution' => $inst, 'role' => $role, 'product_id' => $p ? ($prod[$p] ?? null) : null, 'message' => $msg, 'status' => $st,
                'handled_by' => $st === 'baru' ? null : $konten?->id, 'handled_at' => $st === 'baru' ? null : now(), 'note' => $st === 'selesai' ? 'Dibalas dengan panduan Hubungkan Studio ke Marketplace.' : null,
                'created_at' => now()->subDays($d), 'updated_at' => now()->subDays($d)]);
        }
    }

    // ── Wilayah ───────────────────────────────────────────────────────
    private function regions(): array
    {
        $v = 'Kemendagri (demo) 2026';
        $jabar = Region::create(['code' => '32', 'type' => 'provinsi', 'name' => 'Jawa Barat', 'source_version' => $v, 'center_lat' => -6.9, 'center_lng' => 107.6]);
        $kab = Region::create(['code' => '32.04', 'parent_id' => $jabar->id, 'type' => 'kabupaten', 'name' => 'Kabupaten Bandung', 'source_version' => $v, 'center_lat' => -7.03, 'center_lng' => 107.6]);
        $kota = Region::create(['code' => '32.73', 'parent_id' => $jabar->id, 'type' => 'kota', 'name' => 'Kota Bandung', 'source_version' => $v, 'center_lat' => -6.9147, 'center_lng' => 107.6098]);
        Region::create(['code' => '32.17', 'parent_id' => $jabar->id, 'type' => 'kabupaten', 'name' => 'Kabupaten Bandung Barat', 'source_version' => $v, 'center_lat' => -6.84, 'center_lng' => 107.48]);
        $kecs = [];
        foreach (self::KECAMATAN as [$n, $c, $lat, $lng]) {
            $kecs[$n] = Region::create(['code' => '32.04.'.$c, 'parent_id' => $kab->id, 'type' => 'kecamatan', 'name' => $n, 'source_version' => $v, 'center_lat' => $lat, 'center_lng' => $lng]);
        }
        $kecs['_kota'] = Region::create(['code' => '32.73.01', 'parent_id' => $kota->id, 'type' => 'kecamatan', 'name' => 'Sumur Bandung', 'source_version' => $v, 'center_lat' => -6.9175, 'center_lng' => 107.6191]);
        // Wilayah sekolah demo ekosistem di luar Jawa Barat (Studio/Kelas/Marketplace)
        foreach ([['35', 'Jawa Timur', '35.78', 'Kota Surabaya', -7.2575, 112.7521], ['12', 'Sumatera Utara', '12.71', 'Kota Medan', 3.5952, 98.6722], ['33', 'Jawa Tengah', '33.74', 'Kota Semarang', -6.9667, 110.4167]] as [$pc, $pn, $kc, $kn, $lat, $lng]) {
            $p = Region::create(['code' => $pc, 'type' => 'provinsi', 'name' => $pn, 'source_version' => $v]);
            $k = Region::create(['code' => $kc, 'parent_id' => $p->id, 'type' => 'kota', 'name' => $kn, 'source_version' => $v, 'center_lat' => $lat, 'center_lng' => $lng]);
            $kecs['_'.$kn] = Region::create(['code' => $kc.'.01', 'parent_id' => $k->id, 'type' => 'kecamatan', 'name' => 'Kecamatan Kota '.$kn, 'source_version' => $v, 'center_lat' => $lat, 'center_lng' => $lng]);
        }
        return [$jabar, $kab, $kota, $kecs];
    }

    private function organizations(Region $jabar, Region $kab, Region $kota): array
    {
        $o = fn ($type, $name, $region, $extra = []) => Organization::create(['type' => $type, 'name' => $name, 'region_id' => $region?->id, 'status' => 'aktif'] + $extra);
        return [
            'pemprov' => $o('pemda', 'Pemerintah Provinsi Jawa Barat', $jabar),
            'disdik_prov' => $o('dinas_provinsi', 'Dinas Pendidikan Provinsi Jawa Barat', $jabar),
            'pemkab' => $o('pemda', 'Pemerintah Kabupaten Bandung', $kab),
            'disdik_kab' => $o('dinas_kabkota', 'Dinas Pendidikan Kabupaten Bandung', $kab, ['address' => 'Jl. Raya Soreang Km. 17, Soreang', 'contact_name' => 'Bidang GTK', 'contact_email' => 'gtk@bandungkab.pluto-demo.id']),
            'eo1' => $o('event_organizer', 'CV Pasundan Kreasi Event', $kab, ['address' => 'Jl. Raya Soreang No. 41, Soreang', 'contact_name' => 'Tim Operasional', 'contact_phone' => '022-5891234']),
            'eo2' => $o('event_organizer', 'PT Mitra Acara Priangan', $kab, ['address' => 'Jl. Raya Banjaran No. 77, Banjaran', 'contact_phone' => '022-5945678']),
            'sponsor' => $o('sponsor', 'Yayasan Literasi Digital Nusantara (CSR)', null),
            'kkg' => $o('kkg', 'KKG Gugus 3 Soreang', $kab),
        ];
    }

    private function user(string $name, string $email, string $kind, string $role, ?int $orgId = null, bool $mfa = false): User
    {
        $u = new User(['name' => $name, 'email' => $email, 'kind' => $kind, 'role' => $role, 'status' => 'aktif', 'organization_id' => $orgId, 'email_verified_at' => now()->subMonths(6)]);
        $u->password = $this->pw;
        if ($mfa) {
            $u->mfa_secret = Totp::secret();
            $u->mfa_enabled_at = now()->subMonths(5);
        }
        $u->save();
        return $u;
    }

    private function internalUsers(Organization $pt): void
    {
        $this->admin = $this->user('Rahman Admin (PT SEN)', 'admin@pluto-demo.id', 'internal', 'superadmin', $pt->id, true);
        $this->program = $this->user('Intan Permata (Pengelola Program)', 'program@pluto-demo.id', 'internal', 'program', $pt->id, true);
        $this->finance = $this->user('Bayu Pratama (Keuangan)', 'keuangan@pluto-demo.id', 'internal', 'finance', $pt->id, true);
        $this->user('Sari Melati (Dukungan)', 'dukungan@pluto-demo.id', 'internal', 'support', $pt->id, true);
        $this->user('Dimas Anggara (Analis Data)', 'analis@pluto-demo.id', 'internal', 'analyst', $pt->id, true);
        $this->user('Laras Wening (Konten & Situs)', 'konten@pluto-demo.id', 'internal', 'content', $pt->id, true);
    }

    // ── Sekolah ───────────────────────────────────────────────────────
    private function schools(Region $kab, Region $kota, array $kecs): array
    {
        $out = ['kab' => [], 'eco' => [], 'byKec' => []];
        $seq = 1;
        $levels = ['sd', 'sd', 'smp', 'sd', 'sma', 'smk'];
        $i = 0;
        foreach (self::KECAMATAN as $k => [$n]) {
            $kec = $kecs[$n];
            $count = 4 + ($k % 3 === 0 ? 1 : 0);
            $used = [];
            for ($j = 0; $j < $count; $j++) {
                $lvl = $levels[($k + $j) % count($levels)];
                if ($j === 0) {
                    $lvl = 'sd';
                }
                $tpl = self::SCHOOL_NAMES[$lvl];
                $name = sprintf($tpl[count(array_filter($used, fn ($x) => $x === $lvl)) % count($tpl)], $n);
                $used[] = $lvl;
                if (School::where('name', $name)->exists()) {
                    $name .= ' (Filial)';
                }
                $i++;
                // Sekitar 8% belum dipetakan, 3% menunggu verifikasi lokasi (GIS-03/GIS-06)
                $loc = $i % 13 === 0 ? 'none' : ($i % 31 === 0 ? 'pending' : 'verified');
                $lat = $loc === 'none' ? null : round($kec->center_lat + (mt_rand(-180, 180) / 10000), 7);
                $lng = $loc === 'none' ? null : round($kec->center_lng + (mt_rand(-180, 180) / 10000), 7);
                $s = School::create([
                    'npsn' => '9204'.str_pad((string) $seq++, 4, '0', STR_PAD_LEFT), 'region_id' => $kec->id, 'name' => $name, 'level' => $lvl,
                    'ownership' => str_contains($name, 'PGRI') ? 'swasta' : 'negeri', 'address' => 'Jl. Pendidikan No. '.mt_rand(1, 120).', '.$n, 'village' => 'Desa '.$n,
                    'principal_name' => self::FIRST[mt_rand(0, 49)].' '.self::LAST[mt_rand(0, 27)].', M.Pd.', 'teacher_count' => mt_rand(12, 48), 'student_count' => mt_rand(180, 900), 'counts_as_of' => '2026-07-15',
                    'lat' => $lat, 'lng' => $lng, 'location_status' => $loc, 'location_source' => $loc === 'none' ? null : ($loc === 'pending' ? 'usulan sekolah' : 'verifikasi lapangan'),
                    'location_accuracy' => $loc === 'verified' ? mt_rand(5, 40) : null, 'location_verified_at' => $loc === 'verified' ? now()->subMonths(3) : null,
                    'source' => 'Dapodik (demo)', 'status' => 'terverifikasi', 'verified_at' => now()->subMonths(4), 'is_demo' => true,
                ]);
                $out['kab'][] = $s;
                $out['byKec'][$n][] = $s;
            }
        }
        // Sekolah demo ekosistem (NPSN sama dengan Studio/Kelas/Marketplace)
        foreach ([['90000001', 'SD Negeri Harapan Bangsa', 'sd', '_kota', 'Jl. Merdeka No. 12', -6.9143, 107.6098],
            ['90000011', 'SMP Negeri Cahaya Ilmu', 'smp', '_Kota Surabaya', 'Jl. Pahlawan No. 8', -7.2459, 112.7378],
            ['90000021', 'SMA Negeri Bintang Timur', 'sma', '_Kota Medan', 'Jl. Gatot Subroto No. 101', 3.5897, 98.6553],
            ['90000031', 'SMK Negeri Karya Mandiri', 'smk', '_Kota Semarang', 'Jl. Industri Raya No. 5', -6.9932, 110.4203]] as [$npsn, $name, $lvl, $kk, $addr, $lat, $lng]) {
            $out['eco'][$npsn] = School::create(['npsn' => $npsn, 'region_id' => $kecs[$kk]->id, 'name' => $name, 'level' => $lvl, 'ownership' => 'negeri', 'address' => $addr,
                'teacher_count' => 28, 'student_count' => 520, 'counts_as_of' => '2026-07-15', 'lat' => $lat, 'lng' => $lng, 'location_status' => 'verified', 'location_source' => 'verifikasi lapangan',
                'location_accuracy' => 10, 'location_verified_at' => now()->subMonths(2), 'source' => 'Ekosistem Pluto (demo)', 'status' => 'terverifikasi', 'verified_at' => now()->subMonths(6), 'is_demo' => true]);
        }
        return $out;
    }

    private function teacher(string $name, string $email, School $s, string $from, ?string $subject = null): User
    {
        $u = $this->user($name, $email, 'guru', 'guru');
        TeacherProfile::create(['user_id' => $u->id, 'nuptk' => (string) mt_rand(1000000000, 9999999999).'00'.mt_rand(10, 99), 'position' => 'Guru', 'subject' => $subject ?? self::SUBJECTS[mt_rand(0, 8)], 'privacy_accepted_at' => now()->subMonths(5)]);
        TeacherSchoolHistory::create(['user_id' => $u->id, 'school_id' => $s->id, 'valid_from' => $from, 'reason' => 'penempatan awal']);
        $u->setAttribute('demo_school', $s);
        return $u;
    }

    private function ecosystemTeachers(array $eco): void
    {
        $sd = $eco['90000001'];
        foreach ([['Rina Kartika, S.Pd.', 'rina.kartika', 'Matematika'], ['Bambang Sutrisno, S.Pd.', 'bambang.sutrisno', 'IPAS'], ['Nur Aini, S.Pd.', 'nur.aini', 'Bahasa Indonesia'],
            ['Yohanes Pratama, S.Pd.', 'yohanes.pratama', 'Pendidikan Pancasila'], ['Ahmad Fauzi, S.Pd.', 'ahmad.fauzi', 'Matematika'], ['Dewi Anggraini, S.Pd.', 'dewi.anggraini', 'Seni Budaya'],
            ['Lestari Wulandari, S.Pd.', 'lestari.wulandari', 'Bahasa Inggris']] as [$n, $e, $subj]) {
            $this->teachers['eco'][] = $this->teacher($n, $e.'@sdnharapan.sch.id', $sd, '2019-07-15', $subj);
        }
        $this->teachers['eco'][] = $this->teacher('Andi Saputra, S.Pd.', 'andi.saputra@smpcahaya.sch.id', $eco['90000011'], '2020-07-13', 'Matematika');
        $this->teachers['eco'][] = $this->teacher('Maria Simanjuntak, S.Pd.', 'maria.simanjuntak@smabintang.sch.id', $eco['90000021'], '2018-07-16', 'Fisika');
        $this->teachers['eco'][] = $this->teacher('Joko Widodo Santoso, S.T.', 'joko.santoso@smkkarya.sch.id', $eco['90000031'], '2017-07-17', 'Teknik Mesin');
    }

    private function localTeachers(array $schools): void
    {
        $used = [];
        foreach ($schools as $idx => $s) {
            $n = $s->level === 'paud' ? 3 : 5;
            for ($j = 0; $j < $n; $j++) {
                do {
                    $f = self::FIRST[mt_rand(0, 49)];
                    $l = self::LAST[mt_rand(0, 27)];
                    $slug = strtolower($f.'.'.$l);
                    $k = $slug.(isset($used[$slug]) ? $used[$slug] + 1 : '');
                } while (isset($used[$k]));
                $used[$slug] = ($used[$slug] ?? 0) + 1;
                $used[$k] = 1;
                $this->teachers['kab'][] = $this->teacher("$f $l, S.Pd.", "$k@guru.pluto-demo.id", $s, '2018-07-16');
            }
        }
        // Mutasi guru (MD-03): riwayat sekolah lama tetap tersimpan
        $t = $this->teachers['kab'][7];
        $old = TeacherSchoolHistory::where('user_id', $t->id)->first();
        $old->forceFill(['valid_to' => '2026-07-12'])->save();
        TeacherSchoolHistory::create(['user_id' => $t->id, 'school_id' => $schools[12]->id, 'valid_from' => '2026-07-13', 'reason' => 'mutasi SK Bupati 800/2026', 'actor_id' => $this->admin->id]);
        $t->setAttribute('demo_school', $schools[12]);
    }

    private int $devSeq = 0;

    private function devices(array $schools): void
    {
        $this->deviceRows(array_merge($schools['kab'], array_values($schools['eco'])));
    }

    private function deviceRows(array $list): void
    {
        $n = &$this->devSeq;
        foreach ($list as $i => $s) {
            if ($i % 10 < 7) { // 70% sekolah memiliki IFP
                foreach (range(1, $i % 4 === 0 ? 2 : 1) as $k) {
                    $n++;
                    $pd = PlayerDevice::create(['device_code' => 'PLY-IFP-'.str_pad((string) $n, 4, '0', STR_PAD_LEFT), 'school_id' => $s->id, 'kind' => 'ifp', 'verified_ifp' => true,
                        'label' => "IFP Ruang $k", 'credential_hash' => hash('sha256', 'pmd_demo_'.$n), 'last_sync_at' => $i % 17 === 0 ? now()->subDays(5) : now()->subHours(mt_rand(1, 30)), 'status' => 'aktif']);
                    SchoolDevice::create(['school_id' => $s->id, 'asset_no' => 'IFP-'.$s->npsn.'-'.$k, 'brand' => 'Pluto Board 65"', 'os' => 'Android 13', 'year_received' => 2025,
                        'source' => $i % 2 ? 'APBD 2025' : 'CSR', 'is_ifp' => true, 'status' => 'aktif', 'connectivity' => $i % 5 === 0 ? 'terbatas' : 'baik', 'player_device_id' => $pd->id]);
                    $this->ifpDevices[$s->id][] = $pd->id;
                }
            }
            if ($i % 3 === 0) { // Player di laptop/tablet: tidak dihitung pemanfaatan IFP
                $n++;
                $pd = PlayerDevice::create(['device_code' => 'PLY-LPT-'.str_pad((string) $n, 4, '0', STR_PAD_LEFT), 'school_id' => $s->id, 'kind' => 'laptop', 'verified_ifp' => false,
                    'label' => 'Laptop guru', 'credential_hash' => hash('sha256', 'pmd_demo_'.$n), 'last_sync_at' => now()->subHours(mt_rand(1, 40)), 'status' => 'aktif']);
                $this->otherDevices[$s->id][] = $pd->id;
            }
        }
    }

    // ── Program & workshop ────────────────────────────────────────────
    private function programAndWorkshops(array $orgs, Region $kab, array $kecs): Program
    {
        $program = Program::create([
            'organization_id' => $orgs['disdik_kab']->id, 'sponsor_id' => $orgs['sponsor']->id, 'code' => 'PGP-KBB-2026', 'name' => 'Pelatihan Guru Pluto Kabupaten Bandung 2026/2027',
            'year' => 2026, 'region_id' => $kab->id, 'levels' => ['sd', 'smp', 'sma', 'smk'], 'target_teachers' => 1550, 'target_workshops' => 31, 'budget' => '2325000000',
            'period_start' => '2026-07-01', 'period_end' => '2027-06-30', 'timezone' => self::TZ, 'status' => 'aktif',
            'description' => 'Pilot 31 angkatan (satu per kecamatan) dengan pendampingan 3 bulan dan akses Pluto 12 bulan.',
        ]);
        $plan = MembershipPlan::where('code', 'workshop')->first();
        $ins = [];
        foreach ([['Dr. Wening Prameswari, M.Pd.', 'Desain pembelajaran & asesmen'], ['Fajar Nugraha, S.Kom.', 'Pluto Studio & IFP'], ['Rosalina Hutapea, M.Pd.', 'Microteaching'], ['Taufik Hidayat, M.T.', 'Literasi digital']] as [$n, $e]) {
            $ins[] = Instructor::create(['name' => $n, 'expertise' => $e, 'status' => 'aktif']);
        }
        $statusOf = function (int $i): string {
            return match (true) {
                $i <= 6 => 'dievaluasi', $i <= 9 => 'selesai', $i === 10 => 'berlangsung', $i <= 13 => 'registrasi', $i <= 20 => 'disetujui', $i <= 26 => 'diajukan', default => 'draft',
            };
        };
        $pool = $this->teachers['kab'];
        $eco = $this->teachers['eco'];
        $ti = 0;
        foreach (self::KECAMATAN as $k => [$n]) {
            $i = $k + 1;
            if ($i <= 9) {
                $start = CarbonImmutable::parse('2026-08-04', self::TZ)->addDays(($i - 1) * 14);
            } elseif ($i === 10) {
                $start = $this->today->subDay();
            } else {
                $start = CarbonImmutable::parse('2027-01-05', self::TZ)->addDays(($i - 11) * 14);
            }
            $start = $start->setTime(8, 0);
            $end = $start->addDays(2)->setTime(16, 0);
            $status = $statusOf($i);
            $w = Workshop::create([
                'program_id' => $program->id, 'code' => 'KBB26-'.str_pad((string) $i, 2, '0', STR_PAD_LEFT), 'batch_no' => $i, 'name' => "Workshop Pluto Angkatan $i · Kec. $n",
                'organizer_id' => $i % 2 ? $orgs['eo1']->id : $orgs['eo2']->id, 'venue_name' => $i % 2 ? 'Hotel Sunrise Soreang' : 'Grand Selatan Convention Hotel, Banjaran', 'region_id' => $kecs[$n]->id, 'start_at' => $start->utc(), 'end_at' => $end->utc(), 'timezone' => self::TZ,
                'capacity' => 50, 'jp' => 32, 'method' => 'luring', 'fee' => 0, 'plan_id' => $plan->id, 'mentoring_months' => 3, 'status' => $status,
                'registration_token' => Str::random(24), 'registration_closes_at' => $start->subDays(3)->setTime(23, 59)->utc(),
                'policy_locked_at' => in_array($status, ['berlangsung', 'selesai', 'dievaluasi'], true) ? $start->utc() : null,
                'reconciled_at' => $status === 'dievaluasi' ? $end->addDays(7)->utc() : null,
            ]);
            $prev = null;
            foreach (array_slice(['draft', 'diajukan', 'disetujui', 'registrasi', 'berlangsung', 'selesai', 'dievaluasi'], 0, array_search($status, ['draft', 'diajukan', 'disetujui', 'registrasi', 'berlangsung', 'selesai', 'dievaluasi'], true) + 1) as $st) {
                WorkshopStatusLog::create(['workshop_id' => $w->id, 'from' => $prev, 'to' => $st, 'actor_id' => $this->program->id, 'created_at' => now()]);
                $prev = $st;
            }
            // 6 sesi, total 32 JP
            $sessions = [];
            foreach ([[0, 8, 12, 6, 'Pembukaan & desain pembelajaran'], [0, 13, 16, 5, 'Pluto Studio: membuat materi'], [1, 8, 12, 6, 'IFP & Pluto Player di kelas'],
                [1, 13, 16, 5, 'Pluto Kelas: asesmen & rubrik'], [2, 8, 12, 6, 'Microteaching'], [2, 13, 16, 4, 'Rencana tindak lanjut & penutupan']] as $si => [$d, $h1, $h2, $jp, $title]) {
                $sessions[] = WorkshopSession::create(['workshop_id' => $w->id, 'title' => $title, 'starts_at' => $start->addDays($d)->setTime($h1, 0)->utc(), 'ends_at' => $start->addDays($d)->setTime($h2, 0)->utc(),
                    'jp' => $jp, 'instructor_id' => $ins[$si % 4]->id, 'room' => 'Ballroom '.chr(65 + $si % 2)]);
            }
            foreach ([['akomodasi', 'program', 62500000], ['konsumsi', 'program', 18750000], ['jasa_eo', 'program', 15000000], ['narasumber', 'internal', 12000000], ['transport', 'program', 7500000]] as [$c, $f, $amt]) {
                WorkshopCost::create(['workshop_id' => $w->id, 'component' => $c, 'funding' => $f, 'planned_amount' => $amt,
                    'actual_amount' => in_array($status, ['selesai', 'dievaluasi'], true) ? $amt - mt_rand(0, 20) * 50000 : null, 'status' => in_array($status, ['selesai', 'dievaluasi'], true) ? 'disetujui' : 'draft']);
            }
            // Peserta
            $want = match (true) { $i <= 10 => 50, $i === 11 => 53, $i === 12 => 31, $i === 13 => 12, default => 0 };
            $list = [];
            for ($j = 0; $j < $want; $j++) {
                if ($i === 1 && $j < count($eco)) {
                    $list[] = $eco[$j]; // guru demo ekosistem ikut angkatan 1
                    continue;
                }
                if (! isset($pool[$ti])) {
                    break;
                }
                $list[] = $pool[$ti++];
            }
            $this->participants($w, $list, $sessions, $status, $i);
        }
        return $program;
    }

    private function participants(Workshop $w, array $list, array $sessions, string $status, int $batch): void
    {
        $start = CarbonImmutable::instance($w->start_at)->timezone(self::TZ);
        $end = CarbonImmutable::instance($w->end_at)->timezone(self::TZ);
        $done = in_array($status, ['selesai', 'dievaluasi'], true);
        $seated = 0;
        foreach ($list as $j => $u) {
            $school = $u->getAttribute('demo_school');
            $pStatus = 'confirmed';
            $waitNo = null;
            if ($status === 'registrasi') {
                if ($j >= 50) {
                    $pStatus = 'waitlisted';
                    $waitNo = $j - 49;
                } elseif ($j % 9 === 4) {
                    $pStatus = 'pending';
                }
            }
            if ($done && $j === 47) {
                $pStatus = 'cancelled'; // mengundurkan diri sebelum hari H
            }
            $p = WorkshopParticipant::create([
                'workshop_id' => $w->id, 'user_id' => $u->id, 'school_id' => $school->id, 'status' => $pStatus, 'waitlist_no' => $waitNo, 'source' => $j % 6 === 0 ? 'impor' : 'registrasi',
                'position' => 'Guru', 'grade_subject' => $u->profile?->subject, 'verified_at' => $pStatus === 'pending' ? null : $start->subDays(10)->utc(),
                'confirmed_at' => $pStatus === 'confirmed' ? $start->subDays(10)->utc() : null, 'status_reason' => $pStatus === 'cancelled' ? 'Mengundurkan diri (sakit)' : null,
            ]);
            if ($pStatus !== 'confirmed') {
                continue;
            }
            $seated++;
            if ($status === 'berlangsung') {
                foreach ($sessions as $s) {
                    if ($s->ends_at->isPast() && $j % 11 !== 3) {
                        WorkshopAttendance::create(['participant_id' => $p->id, 'session_id' => $s->id, 'checked_at' => $s->starts_at->copy()->addMinutes(mt_rand(-10, 25)), 'status' => 'hadir', 'method' => 'qr']);
                    }
                }
                if ($j < 45) {
                    Assessment::create(['participant_id' => $p->id, 'type' => 'pre', 'score' => mt_rand(35, 70), 'taken_at' => $start->setTime(8, 30)->utc(), 'recorded_by' => $this->program->id]);
                }
                continue;
            }
            if (! $done) {
                continue;
            }
            // Profil kelulusan: sebagian kecil tidak memenuhi kehadiran/post-test
            $miss = $j % 23 === 5 ? 2 : ($j % 17 === 9 ? 1 : 0);
            foreach ($sessions as $si => $s) {
                if ($si >= 6 - $miss && $miss) {
                    continue;
                }
                WorkshopAttendance::create(['participant_id' => $p->id, 'session_id' => $s->id, 'checked_at' => $s->starts_at->copy()->addMinutes(mt_rand(-10, 20)), 'status' => 'hadir',
                    'method' => $j % 15 === 0 ? 'manual' : 'qr', 'corrected_by' => $j % 15 === 0 ? $this->program->id : null, 'reason' => $j % 15 === 0 ? 'Ponsel peserta mati; dicek daftar hadir kertas' : null]);
            }
            $pre = mt_rand(35, 68);
            $post = $j % 19 === 7 ? mt_rand(55, 68) : min(100, max($pre + mt_rand(12, 30), mt_rand(72, 94)));
            Assessment::create(['participant_id' => $p->id, 'type' => 'pre', 'score' => $pre, 'passed' => null, 'taken_at' => $start->setTime(8, 30)->utc(), 'recorded_by' => $this->program->id]);
            Assessment::create(['participant_id' => $p->id, 'type' => 'post', 'score' => $post, 'passed' => $post >= 70, 'taken_at' => $end->setTime(14, 30)->utc(), 'recorded_by' => $this->program->id]);
            Assessment::create(['participant_id' => $p->id, 'type' => 'microteaching', 'score' => mt_rand(70, 95), 'passed' => true, 'taken_at' => $end->setTime(10, 0)->utc(), 'recorded_by' => $this->program->id]);
            foreach ([1, 2] as $k) {
                PracticeTask::create(['participant_id' => $p->id, 'content_uuid' => (string) Str::uuid(), 'title' => "Materi praktik $k: ".($u->profile?->subject ?? 'Umum'), 'score' => mt_rand(72, 96),
                    'status' => 'lulus', 'reviewer_id' => $this->program->id, 'reviewed_at' => $end->utc(), 'rubric_scores' => ['tujuan' => 4, 'interaktivitas' => 3, 'asesmen' => 4]]);
            }
            WorkshopSurvey::create(['participant_id' => $p->id, 'overall' => mt_rand(4, 5), 'material' => mt_rand(3, 5), 'instructor' => mt_rand(4, 5), 'venue' => mt_rand(3, 5),
                'obstacles' => $j % 7 === 0 ? 'Koneksi internet sekolah terbatas untuk sinkron materi.' : null]);
            $eligible = ! $miss && $post >= 70;
            if ($eligible) {
                $seq = Certificate::whereHas('participant', fn ($q) => $q->where('workshop_id', $w->id))->count() + 1;
                Certificate::create(['participant_id' => $p->id, 'serial' => 'PE/'.$w->code.'/'.str_pad((string) $seq, 3, '0', STR_PAD_LEFT), 'verify_code' => strtolower(Str::random(16)),
                    'issued_at' => $end->addDays(2)->utc(), 'issued_by' => $this->program->id,
                    'snapshot' => ['name' => $u->name, 'school' => $u->getAttribute('demo_school')->name, 'workshop' => $w->name, 'code' => $w->code, 'jp' => $w->jp,
                        'start' => $start->toDateString(), 'end' => $end->toDateString(), 'program' => $w->program->name]]);
                $p->forceFill(['status' => 'completed', 'completed_at' => $end->addDays(2)->utc()])->save();
            } else {
                $p->forceFill(['status' => 'attended'])->save();
            }
            $u->setAttribute('demo_workshop_end', $end);
            $this->teachers['cohort'][] = $u;
        }
        // Rooming (WS-06): angkatan 1 (selesai) dan angkatan 11 (registrasi) memakai 25 kamar twin
        if (in_array($batch, [1, 11], true)) {
            $rooms = [];
            for ($r = 1; $r <= 25; $r++) {
                $rooms[] = Room::create(['workshop_id' => $w->id, 'number' => (string) (200 + $r), 'type' => 'twin', 'capacity' => 2]);
            }
            $ps = WorkshopParticipant::where('workshop_id', $w->id)->whereIn('status', ['confirmed', 'attended', 'completed'])->orderBy('id')->get();
            foreach ($ps as $k => $p) {
                if ($k >= 50) {
                    break;
                }
                RoomAllocation::create(['room_id' => $rooms[intdiv($k, 2)]->id, 'participant_id' => $p->id, 'stay_from' => $start->subDay()->toDateString(), 'stay_to' => $end->toDateString(),
                    'special_needs' => $k === 6 ? 'Kamar lantai dasar (lutut)' : null, 'diet' => $k % 12 === 0 ? 'Vegetarian' : null]);
            }
        }
    }

    // ── Kontrak & billing ─────────────────────────────────────────────
    private function contracts(array $orgs, Program $program, array $schools): Membership
    {
        $svc = app(Memberships::class);
        $bill = app(Billing::class);
        $plan = MembershipPlan::where('code', 'workshop')->first();
        $m = $svc->create(['plan_id' => $plan->id, 'payer_org_id' => $orgs['disdik_kab']->id, 'funding_source' => 'apbd', 'period_start' => '2026-08-01', 'months' => 12,
            'seat_limit' => 1550, 'workshop_id' => null, 'notes' => 'Akses 12 bulan pasca-workshop untuk seluruh angkatan program.'], $this->finance);
        $svc->activate($m, $this->finance, 'SPK 027/Disdik-KBB/VII/2026');
        foreach ($this->teachers['cohort'] as $u) {
            $from = $u->getAttribute('demo_workshop_end')->toDateString();
            DB::table('membership_seats')->insert(['membership_id' => $m->id, 'user_id' => $u->id, 'valid_from' => $from, 'valid_to' => $m->period_end->toDateString(), 'actor_id' => $this->program->id, 'created_at' => now(), 'updated_at' => now()]);
        }
        // Tagihan termin (BIL-01..04)
        $items = fn ($desc, $qty, $price) => [['description' => $desc, 'quantity' => $qty, 'months' => 1, 'unit_price' => $price, 'discount' => 0, 'tax_rate' => config('hub.tax_rate', 11)]];
        $head = ['membership_id' => $m->id, 'payer_org_id' => $orgs['disdik_kab']->id, 'payer_name' => $orgs['disdik_kab']->name, 'billing_address' => $orgs['disdik_kab']->address, 'funding_source' => 'apbd'];
        $t1 = $bill->create($head + ['period_start' => '2026-08-01', 'period_end' => '2026-10-31', 'notes' => 'Termin 1'], $items('Termin 1: workshop angkatan 1–6 & akses Pluto', 1, '465000000'), $this->finance);
        $bill->issue($t1, $this->finance, 30);
        $p1 = $bill->record(['external_ref' => 'SP2D-KBB-2026-0911', 'method' => 'transfer', 'amount' => $t1->fresh()->total, 'paid_at' => now()->subDays(40), 'payer_name' => 'BUD Kab. Bandung'], $this->finance);
        $bill->verifyAndAllocate($p1, [$t1->id => (string) $t1->fresh()->total], $this->finance);
        $t2 = $bill->create($head + ['period_start' => '2026-11-01', 'period_end' => '2027-01-31', 'notes' => 'Termin 2'], $items('Termin 2: workshop angkatan 7–13 & pendampingan', 1, '542500000'), $this->finance);
        $bill->issue($t2, $this->finance, 30);
        $p2 = $bill->record(['external_ref' => 'SP2D-KBB-2026-1203', 'method' => 'transfer', 'amount' => '300000000', 'paid_at' => now()->subDays(6), 'payer_name' => 'BUD Kab. Bandung'], $this->finance);
        $bill->verifyAndAllocate($p2, [$t2->id => '300000000'], $this->finance);
        $t3 = $bill->create($head + ['period_start' => '2027-02-01', 'period_end' => '2027-06-30', 'notes' => 'Termin 3 (draft)'], $items('Termin 3: workshop angkatan 14–31', 1, '1317500000'), $this->finance);

        // Paket institusi SD Negeri Harapan Bangsa (BOS) yang akan berakhir: memicu pengingat perpanjangan
        $sd = $schools['eco']['90000001'];
        $inst = $svc->create(['plan_id' => MembershipPlan::where('code', 'institusi')->value('id'), 'school_id' => $sd->id, 'funding_source' => 'bos', 'period_start' => $this->today->subMonths(12)->addDays(20)->toDateString(),
            'months' => 12, 'seat_limit' => 20, 'notes' => 'Kontrak sekolah dari ekosistem Pluto Kelas.'], $this->finance);
        $inv = $bill->fromMembership($inst, $this->finance);
        $bill->issue($inv, $this->finance, 14);
        $pp = $bill->record(['external_ref' => 'TRF-HB-20251201', 'method' => 'transfer', 'amount' => $inv->fresh()->total, 'paid_at' => now()->subMonths(11), 'payer_name' => 'SD Negeri Harapan Bangsa'], $this->finance);
        $bill->verifyAndAllocate($pp, [$inv->id => (string) $inv->fresh()->total], $this->finance);
        foreach ($this->teachers['eco'] as $k => $u) {
            if ($k < 7) {
                DB::table('membership_seats')->insert(['membership_id' => $inst->id, 'user_id' => $u->id, 'valid_from' => $inst->period_start->toDateString(), 'valid_to' => $inst->period_end->toDateString(), 'actor_id' => $this->finance->id, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        // Individual guru mandiri dengan invoice jatuh tempo (BIL-07)
        $andi = collect($this->teachers['eco'])->firstWhere('email', 'andi.saputra@smpcahaya.sch.id');
        $ind = $svc->create(['plan_id' => MembershipPlan::where('code', 'individual')->value('id'), 'payer_user_id' => $andi->id, 'funding_source' => 'mandiri', 'period_start' => $this->today->addDays(3)->toDateString(), 'months' => 12, 'seat_limit' => 1], $this->finance);
        $iv = $bill->fromMembership($ind, $this->finance);
        $bill->issue($iv, $this->finance, 7);
        Carbon::setTestNow();
        $iv->forceFill(['issued_at' => now()->subDays(20), 'due_at' => now()->subDays(13)->toDateString()])->save();
        $bill->markOverdue();
        // Pembayaran menunggu verifikasi (bukti transfer)
        $bill->record(['external_ref' => 'TRF-ANDI-1209', 'method' => 'transfer', 'amount' => '1200000', 'paid_at' => now()->subDays(1), 'payer_name' => 'Andi Saputra'], $andi);
        return $m;
    }

    // ── Telemetri (ACT-01..07, CNT-01..07) ────────────────────────────
    private function activity(Program $program): void
    {
        // Ditulis bertahap (per guru dan per 500 baris) agar seeder tetap hemat memori di hosting dengan memory_limit 128 MB.
        DB::connection()->disableQueryLog();
        $events = [];
        $contents = [];
        $schoolDay = [];
        $cnt = [];
        $flush = function (bool $force = false) use (&$events, &$contents) {
            if ($force || count($events) >= 500) {
                foreach (array_chunk($events, 500) as $c) {
                    DB::table('activity_events')->insert($c);
                }
                $events = [];
            }
            if ($force || count($contents) >= 300) {
                foreach (array_chunk($contents, 300) as $c) {
                    DB::table('learning_contents')->insert($c);
                }
                $contents = [];
            }
        };
        $profiles = ['sangat_aktif' => [0.60, 3], 'aktif' => [0.28, 2], 'kurang' => [0.08, 1], 'login' => [0.12, 0], 'berhenti' => [0.35, 2], 'belum' => [0, 0]];
        $pick = function (int $k): string {
            $r = $k % 20;
            return match (true) { $r < 3 => 'sangat_aktif', $r < 9 => 'aktif', $r < 13 => 'kurang', $r < 15 => 'login', $r < 18 => 'berhenti', default => 'belum' };
        };
        $titles = ['Pecahan senilai', 'Siklus air', 'Teks narasi', 'Gotong royong', 'Daily routines', 'Gambar ilustrasi', 'Bilangan bulat', 'Energi terbarukan'];
        $cohort = $this->teachers['cohort'];
        $inCohort = array_flip(array_map(fn ($x) => $x->id, $cohort));
        foreach ($this->teachers['eco'] as $u) {
            if (! isset($inCohort[$u->id])) {
                $u->setAttribute('demo_workshop_end', $this->today->subMonths(5));
                $cohort[] = $u;
            }
        }
        $todayStr = $this->today->toDateString();
        foreach ($cohort as $k => $u) {
            $school = $u->getAttribute('demo_school');
            $sid = $school->id;
            $subj = $u->profile?->subject ?? 'Matematika';
            $prof = str_contains($u->email, '.sch.id') ? 'sangat_aktif' : $pick($k);
            [$rate, $meaningful] = $profiles[$prof];
            $endDay = $u->getAttribute('demo_workshop_end');
            $d = $endDay->addDay();
            $stopStr = $d->addDays(18)->toDateString();
            $userDay = [];
            while (($ds = $d->toDateString()) <= $todayStr) {
                $active = ! $d->isWeekend() && (mt_rand(0, 1000) / 1000) < $rate && ($prof !== 'berhenti' || $ds < $stopStr);
                if ($prof === 'login') {
                    $active = $d->dayOfWeek === 1;
                }
                if ($active) {
                    $t = $d->setTime(mt_rand(6, 15), mt_rand(0, 59));
                    $events[] = $this->ev($u, $school, null, 'LOGIN_SUCCESS', mt_rand(0, 3) ? 'STUDIO' : 'KELAS', $t, null);
                    $row = ['user_id' => $u->id, 'school_id' => $sid, 'local_date' => $ds, 'login_count' => 1, 'meaningful_count' => 0, 'new_contents' => 0, 'playback_count' => 0];
                    $sk = $sid.'|'.$ds;
                    for ($m = 0; $m < $meaningful; $m++) {
                        $t2 = $t->addMinutes(10 + $m * 25);
                        $roll = mt_rand(0, 9);
                        if ($roll < 4) {
                            $uuid = (string) Str::uuid();
                            $at = $t2->utc()->format('Y-m-d H:i:s');
                            $contents[] = ['uuid' => $uuid, 'creator_id' => $u->id, 'school_id' => $sid, 'title' => $subj.': '.$titles[mt_rand(0, 7)].' (kelas '.mt_rand(1, 6).')',
                                'level' => $school->level, 'subject' => $subj, 'type' => ['presentasi', 'kuis', 'video interaktif'][mt_rand(0, 2)], 'status' => mt_rand(0, 2) ? 'validated' : 'draft',
                                'validated_at' => $at, 'validated_by_name' => $u->name, 'validator_role' => 'guru', 'excluded' => false, 'version_count' => 1, 'source_created_at' => $at, 'created_at' => $at, 'updated_at' => $at];
                            $events[] = $this->ev($u, $school, null, 'CONTENT_CREATED', 'STUDIO', $t2, $uuid);
                            $row['new_contents']++;
                            $ck = $sid.'|'.$t2->timezone(self::TZ)->toDateString();
                            $cnt[$ck] = ($cnt[$ck] ?? 0) + 1;
                        } elseif ($roll < 8) {
                            $dev = null;
                            if (! empty($this->ifpDevices[$sid]) && mt_rand(0, 9) < 8) {
                                $dev = $this->ifpDevices[$sid][0];
                            } elseif (! empty($this->otherDevices[$sid])) {
                                $dev = $this->otherDevices[$sid][0];
                            }
                            $events[] = $this->ev($u, $school, $dev, 'PLAYER_SESSION_COMPLETED', 'PLAYER', $t2, null, ['duration_sec' => mt_rand(600, 2400)]);
                            $row['playback_count']++;
                            $schoolDay[$sk]['ifp'] = ($schoolDay[$sk]['ifp'] ?? 0) + ($dev && in_array($dev, $this->ifpDevices[$sid] ?? [], true) ? 1 : 0);
                            $schoolDay[$sk]['dev'] = ($schoolDay[$sk]['dev'] ?? 0) + ($dev ? 1 : 0);
                        } else {
                            $events[] = $this->ev($u, $school, null, mt_rand(0, 1) ? 'CLASS_CREATED' : 'ASSESSMENT_CREATED', 'KELAS', $t2, null);
                        }
                        $row['meaningful_count']++;
                    }
                    if ($meaningful) {
                        $schoolDay[$sk]['users'] = ($schoolDay[$sk]['users'] ?? 0) + 1;
                    }
                    $userDay[] = $row + ['created_at' => now(), 'updated_at' => now()];
                }
                $d = $d->addDay();
            }
            foreach (array_chunk($userDay, 500) as $c) {
                DB::table('user_daily_statistics')->insert($c);
            }
            $flush();
        }
        $flush(true);
        DB::table('content_versions')->insertUsing(['content_id', 'version', 'validated_at', 'created_at'], DB::table('learning_contents')->selectRaw('id, 1, validated_at, source_created_at'));
        // Materi uji/templat dikecualikan dari KPI (CNT-07)
        DB::table('learning_contents')->insert(['uuid' => (string) Str::uuid(), 'creator_id' => $cohort[0]->id, 'school_id' => $cohort[0]->getAttribute('demo_school')->id, 'title' => 'Templat uji workshop (jangan dihitung)', 'status' => 'draft',
            'excluded' => true, 'excluded_reason' => 'template uji', 'version_count' => 1, 'source_created_at' => now()->subDays(30), 'created_at' => now(), 'updated_at' => now()]);
        // Statistik sekolah harian
        $eligible = [];
        foreach ($cohort as $u) {
            $eligible[$u->getAttribute('demo_school')->id][] = $u->getAttribute('demo_workshop_end')->toDateString();
        }
        $rows = [];
        foreach ($schoolDay as $sk => $v) {
            [$sid, $date] = explode('|', $sk);
            $rows[] = ['school_id' => (int) $sid, 'local_date' => $date, 'eligible_users' => count(array_filter($eligible[$sid] ?? [], fn ($e) => $e <= $date)),
                'active_users' => $v['users'] ?? 0, 'contents' => $cnt[$sk] ?? 0, 'ifp_sessions' => $v['ifp'] ?? 0, 'device_sessions' => $v['dev'] ?? 0, 'created_at' => now(), 'updated_at' => now()];
            if (count($rows) >= 500) {
                DB::table('school_daily_statistics')->insert($rows);
                $rows = [];
            }
        }
        if ($rows) {
            DB::table('school_daily_statistics')->insert($rows);
        }
        // Sesi pengguna untuk sebagian guru
        foreach (array_slice($cohort, 0, 40) as $u) {
            DB::table('user_sessions')->insert(['user_id' => $u->id, 'session_ref' => Str::random(12), 'source' => 'STUDIO', 'started_at' => now()->subHours(mt_rand(2, 90)), 'ended_at' => null, 'created_at' => now(), 'updated_at' => now()]);
        }
        // Satu event gagal diproses (dead-letter) untuk demo replay (ARC-03)
        DB::table('dead_letters')->insert(['source' => 'PLAYER', 'reference' => 'batch PLY-IFP-0003/2026-12-12', 'payload' => json_encode(['event_id' => (string) Str::uuid(), 'schema_version' => 1, 'event_type' => 'PLAYER_SESSION_COMPLETED', 'occurred_at' => now()->subDays(2)->toIso8601String(), 'metadata' => ['duration_sec' => 900]]),
            'error' => 'Timeout database saat menulis statistik (simulasi)', 'attempts' => 3, 'status' => 'gagal', 'created_at' => now()->subDays(2), 'updated_at' => now()->subDays(2)]);
    }

    private function ev(User $u, School $s, ?int $device, string $type, string $source, CarbonImmutable $t, ?string $content, array $meta = []): array
    {
        $occ = $t->utc();
        return ['event_id' => (string) Str::uuid(), 'user_id' => $u->id, 'school_id' => $s->id, 'device_id' => $device, 'content_uuid' => $content, 'type' => $type, 'source' => $source,
            'occurred_at' => $occ->format('Y-m-d H:i:s'), 'received_at' => $occ->addMinutes(mt_rand(0, 90))->format('Y-m-d H:i:s'), 'local_date' => $t->toDateString(), 'schema_version' => 1,
            'meaningful' => in_array($type, \App\Services\Telemetry::MEANINGFUL, true), 'late' => false, 'clock_skew' => false, 'metadata' => $meta ? json_encode($meta) : null];
    }

    // ── Portal pemerintah (GOV-01..05) ────────────────────────────────
    private function government(array $orgs, Region $jabar, Region $kab, array $kecs, array $schools, Program $program): void
    {
        $mk = function (string $name, string $email, string $orgKey, string $role, string $title, array $scopes, array $extra = []) use ($orgs) {
            $u = $this->user($name, $email, 'pemerintah', 'pejabat', $orgs[$orgKey]->id, true);
            $a = GovernmentAssignment::create(['user_id' => $u->id, 'organization_id' => $orgs[$orgKey]->id, 'role_code' => $role, 'position_title' => $title,
                'valid_from' => '2026-07-01', 'valid_to' => $extra['valid_to'] ?? '2027-06-30', 'status' => $extra['status'] ?? 'aktif', 'approved_by' => $this->admin->id, 'approved_at' => now()->subMonths(5),
                'approval_ref' => 'Surat Kuasa Akses Data No. '.mt_rand(100, 999).'/2026', 'revoked_at' => $extra['revoked_at'] ?? null, 'revoked_reason' => $extra['revoked_reason'] ?? null]);
            foreach ($scopes as $s) {
                GovernmentAccessScope::create(['assignment_id' => $a->id] + $s);
            }
            return $u;
        };
        $mk('H. Dedi Supardi (Gubernur)', 'gubernur@jabarprov.pluto-demo.id', 'pemprov', 'gubernur', 'Gubernur Jawa Barat', [['region_id' => $jabar->id, 'permission' => 'aggregate']]);
        $mk('Dr. Wahyu Mijaya (Kadisdik Prov)', 'kadisdik@jabarprov.pluto-demo.id', 'disdik_prov', 'dinas_provinsi', 'Kepala Dinas Pendidikan Provinsi Jawa Barat', [
            ['region_id' => $jabar->id, 'education_level' => 'sma', 'permission' => 'detail'], ['region_id' => $jabar->id, 'education_level' => 'smk', 'permission' => 'detail'],
            ['region_id' => $jabar->id, 'education_level' => 'sma', 'permission' => 'export'], ['region_id' => $jabar->id, 'education_level' => 'smk', 'permission' => 'export'], ['region_id' => $jabar->id, 'permission' => 'aggregate']]);
        $mk('H. Dadang Hermawan (Bupati)', 'bupati@bandungkab.pluto-demo.id', 'pemkab', 'bupati', 'Bupati Bandung', [['region_id' => $kab->id, 'permission' => 'aggregate'], ['region_id' => $kab->id, 'permission' => 'export']]);
        $mk('Ruli Hadiana, S.Pd., M.M. (Disdik Kab)', 'disdik@bandungkab.pluto-demo.id', 'disdik_kab', 'dinas_kabkota', 'Kabid GTK Dinas Pendidikan Kab. Bandung', [
            ['region_id' => $kab->id, 'education_level' => 'sd', 'permission' => 'detail'], ['region_id' => $kab->id, 'education_level' => 'smp', 'permission' => 'detail'], ['region_id' => $kab->id, 'permission' => 'aggregate'],
            ['region_id' => $kab->id, 'permission' => 'followup'], ['region_id' => $kab->id, 'permission' => 'export'], ['program_id' => $program->id, 'permission' => 'aggregate']]);
        $mk('Euis Komalasari, M.Pd. (Pengawas)', 'pengawas.soreang@bandungkab.pluto-demo.id', 'disdik_kab', 'pengawas', 'Pengawas Sekolah Wilayah Soreang–Kutawaringin', [
            ['region_id' => $kecs['Soreang']->id, 'permission' => 'detail'], ['region_id' => $kecs['Kutawaringin']->id, 'permission' => 'detail'],
            ['region_id' => $kecs['Soreang']->id, 'permission' => 'followup'], ['region_id' => $kecs['Kutawaringin']->id, 'permission' => 'followup']]);
        $ks = $schools['byKec']['Soreang'][0];
        $mk('Asep Saepudin, M.Pd. (Kepala Sekolah)', 'kepsek.soreang1@bandungkab.pluto-demo.id', 'disdik_kab', 'kepala_sekolah', 'Kepala '.$ks->name, [['school_id' => $ks->id, 'permission' => 'detail'], ['school_id' => $ks->id, 'permission' => 'followup']]);
        // Penugasan yang sudah berakhir: akun tidak dapat masuk (GOV-01)
        $mk('Drs. Mulyadi (mantan Kabid)', 'mantan.kabid@bandungkab.pluto-demo.id', 'disdik_kab', 'dinas_kabkota', 'Kabid GTK (2024–2026)', [['region_id' => $kab->id, 'permission' => 'detail']],
            ['valid_to' => '2026-06-30', 'status' => 'dicabut', 'revoked_at' => now()->subMonths(5), 'revoked_reason' => 'Mutasi jabatan']);
        DataSharingAgreement::create(['organization_id' => $orgs['disdik_kab']->id, 'number' => 'PKS 045/Disdik-KBB/2026', 'purpose' => 'Monitoring dan evaluasi program pelatihan guru Pluto',
            'allowed_fields' => ['agregat sekolah', 'nama guru', 'status workshop', 'kelas aktivitas'], 'retention_months' => 24, 'effective_from' => '2026-07-01', 'effective_to' => '2027-12-31', 'status' => 'aktif']);
        // Akun Event Organizer (WS-06/07)
        $this->user('Rizal Ramdhani (EO Pasundan Kreasi)', 'operasional@eo.pluto-demo.id', 'eo', 'eo', $orgs['eo1']->id);
        $this->user('Nadia Putri (EO Mitra Acara)', 'nadia@eo.pluto-demo.id', 'eo', 'eo', $orgs['eo2']->id);
        // Target KPI per program
        foreach (KpiDefinition::all() as $def) {
            if ($def->default_target !== null) {
                KpiTarget::create(['kpi_id' => $def->id, 'program_id' => $program->id, 'region_id' => null, 'period' => '2026/2027', 'value' => $def->default_target, 'version' => 1]);
            }
        }
    }

    private function integrationTokens(): void
    {
        foreach (['STUDIO', 'KELAS', 'MARKETPLACE', 'PLAYER'] as $src) {
            ApiToken::create(['name' => 'Integrasi Pluto '.ucfirst(strtolower($src)).' (demo)', 'kind' => 'service', 'source' => $src, 'token_hash' => hash('sha256', 'pms_demo_'.strtolower($src).'_2026'),
                'abilities' => ['events:write', 'memberships:read', 'schools:read'], 'created_by' => $this->admin->id]);
        }
    }

    // ── CRM (CRM-01..07) ──────────────────────────────────────────────
    private function crm(Program $program, array $schools): void
    {
        $support = User::where('email', 'dukungan@pluto-demo.id')->first();
        $pengawas = User::where('email', 'pengawas.soreang@bandungkab.pluto-demo.id')->first();
        $soreang = $schools['byKec']['Soreang'][1];
        $t = FollowUpTask::create(['category' => 'pendampingan', 'title' => 'Kunjungan pendampingan guru belum membuat materi', 'school_id' => $soreang->id, 'region_id' => $soreang->region_id,
            'program_id' => $program->id, 'assigned_to' => $pengawas->id, 'created_by' => $this->program->id, 'due_at' => $this->today->addDays(5)->toDateString(), 'priority' => 'tinggi', 'status' => 'in_progress']);
        TaskLog::create(['task_id' => $t->id, 'actor_id' => $this->program->id, 'from' => null, 'to' => 'assigned', 'note' => 'Ditugaskan ke pengawas wilayah', 'created_at' => now()->subDays(3)]);
        TaskLog::create(['task_id' => $t->id, 'actor_id' => $pengawas->id, 'from' => 'assigned', 'to' => 'in_progress', 'note' => 'Jadwal kunjungan Kamis', 'created_at' => now()->subDays(1)]);
        $t2 = FollowUpTask::create(['category' => 'teknis', 'title' => 'IFP tidak sinkron lebih dari 3 hari', 'school_id' => $schools['kab'][17]->id, 'region_id' => $schools['kab'][17]->region_id,
            'program_id' => $program->id, 'assigned_to' => $support->id, 'created_by' => $support->id, 'due_at' => $this->today->addDays(2)->toDateString(), 'priority' => 'sedang', 'status' => 'resolved',
            'evidence' => 'Foto layar pengaturan jaringan', 'result' => 'Router sekolah diganti; sinkron normal.']);
        TaskLog::create(['task_id' => $t2->id, 'actor_id' => $support->id, 'from' => 'in_progress', 'to' => 'resolved', 'note' => 'Selesai', 'created_at' => now()]);
        $rina = User::where('email', 'rina.kartika@sdnharapan.sch.id')->first();
        $tk = SupportTicket::create(['number' => 'TKT-2026-0001', 'user_id' => $rina->id, 'school_id' => $schools['eco']['90000001']->id, 'category' => 'akun', 'subject' => 'Sertifikat belum muncul di Studio',
            'priority' => 'sedang', 'sla_due_at' => now()->addHours(20), 'assigned_to' => $support->id, 'status' => 'open']);
        TicketMessage::create(['ticket_id' => $tk->id, 'author_id' => $rina->id, 'body' => 'Selamat siang, sertifikat angkatan 1 sudah terbit di Pluto Edukasi tetapi belum terlihat di profil Studio saya.']);
        TicketMessage::create(['ticket_id' => $tk->id, 'author_id' => $support->id, 'body' => 'Sedang kami cek sinkronisasi profil. Catatan internal: cek cache Studio.', 'internal' => true]);
    }

    private function misc(array $schools, array $kecs): void
    {
        $guru = $this->teachers['kab'][count($this->teachers['kab']) - 1];
        SchoolRequest::create(['npsn' => '20231234', 'name' => 'MI Al-Hidayah Cangkuang', 'level' => 'sd', 'region_id' => $kecs['Cangkuang']->id, 'address' => 'Kp. Babakan RT 02/05', 'requested_by' => $guru->id, 'status' => 'menunggu', 'notes' => 'Diajukan saat registrasi workshop']);
        IdentityConflict::create(['user_id' => $guru->id, 'candidate_user_id' => $this->teachers['kab'][count($this->teachers['kab']) - 2]->id, 'reason' => 'NUPTK sama dengan akun lain', 'payload' => ['nuptk' => 'demo'], 'status' => 'menunggu']);
        $s = collect($schools['kab'])->firstWhere('location_status', 'pending');
        if ($s) {
            DB::table('school_location_changes')->insert(['school_id' => $s->id, 'old_lat' => null, 'old_lng' => null, 'new_lat' => $s->lat, 'new_lng' => $s->lng, 'old_status' => 'none', 'new_status' => 'pending',
                'source' => 'usulan sekolah', 'reason' => 'Operator sekolah mengusulkan titik dari ponsel', 'actor_id' => $guru->id, 'created_at' => now()->subDays(2)]);
        }
    }
}
