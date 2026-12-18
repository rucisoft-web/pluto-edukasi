<?php

namespace Database\Seeders;

use App\Models\DataSharingAgreement;
use App\Models\FollowUpTask;
use App\Models\GovernmentAccessScope;
use App\Models\GovernmentAssignment;
use App\Models\Instructor;
use App\Models\KpiDefinition;
use App\Models\KpiTarget;
use App\Models\MembershipPlan;
use App\Models\Organization;
use App\Models\Program;
use App\Models\Region;
use App\Models\School;
use App\Models\SchoolRequest;
use App\Models\SupportTicket;
use App\Models\TaskLog;
use App\Models\TicketMessage;
use App\Models\User;
use App\Models\Workshop;
use App\Models\WorkshopCost;
use App\Models\WorkshopSession;
use App\Models\WorkshopStatusLog;
use App\Services\Billing;
use App\Services\Memberships;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Wilayah pilot tambahan untuk demo: Kota Administrasi Jakarta Utara (DKI Jakarta) dan Provinsi Bengkulu.
 * Masing-masing punya sekolah, guru, perangkat, program, workshop di semua status, peserta, kontrak,
 * tagihan, akun pejabat dengan scope, tugas tindak lanjut, dan tiket. Nama pejabat fiktif.
 */
trait DemoPilotRegions
{
    private function pilotConfigs(): array
    {
        return [
            'jakut' => [
                'prov' => ['31', 'DKI Jakarta', -6.2, 106.83],
                'kabs' => [['31.72', 'kota', 'Kota Administrasi Jakarta Utara', -6.1385, 106.8640, [
                    ['Penjaringan', '01', -6.1260, 106.7800], ['Tanjung Priok', '02', -6.1320, 106.8710], ['Koja', '03', -6.1170, 106.9060],
                    ['Cilincing', '04', -6.1300, 106.9450], ['Pademangan', '05', -6.1280, 106.8400], ['Kelapa Gading', '06', -6.1590, 106.9050]]]],
                'npsn' => '9172', 'mail' => 'guru-jakut.pluto-demo.id', 'code' => 'JKU26',
                'levels' => ['sd', 'sd', 'sd', 'smp', 'smp', 'sma', 'smk', 'sd'], 'per_school' => 6,
                'names' => ['sd' => ['SD Negeri %s 01', 'SD Negeri %s 02', 'SD Negeri %s 03', 'SD Negeri %s 04'], 'smp' => ['SMP Negeri %s', 'SMP Islam Al-Falah %s'], 'sma' => ['SMA Negeri %s'], 'smk' => ['SMK Negeri %s']],
                'first' => ['Ahmad', 'Siti', 'Rudi', 'Nurhasanah', 'Fadli', 'Rina', 'Bambang', 'Yuliana', 'Hendra', 'Maya', 'Irfan', 'Desi', 'Agus', 'Ratna', 'Taufik', 'Novi', 'Bayu', 'Wulan',
                    'Rizal', 'Lia', 'Andi', 'Mega', 'Dodi', 'Fitri', 'Yusuf', 'Sari', 'Arif', 'Dina', 'Benny', 'Tika', 'Joko', 'Melati', 'Reza', 'Indah', 'Samsul', 'Ayu', 'Wahyu', 'Rosa', 'Imam', 'Lestari'],
                'last' => ['Saputra', 'Hasibuan', 'Siregar', 'Rahman', 'Wijaya', 'Kusuma', 'Lubis', 'Nasution', 'Simatupang', 'Gultom', 'Pratama', 'Hakim', 'Santoso', 'Hidayat', 'Purba',
                    'Tambunan', 'Maulana', 'Firdaus', 'Rosyid', 'Ramadhan', 'Panjaitan', 'Effendi', 'Syahputra', 'Nugroho'],
                'subjects' => ['Matematika', 'Bahasa Indonesia', 'IPAS', 'Pendidikan Pancasila', 'Bahasa Inggris', 'Seni Budaya', 'PJOK', 'Informatika', 'PLBJ (Betawi)'],
                'program' => ['PGP-JAKUT-2026', 'Pelatihan Guru Pluto Jakarta Utara 2026/2027', 600, 12, '960000000', 'Pelatihan guru SD–SMK di 6 kecamatan Jakarta Utara, dua angkatan per kecamatan, dengan pendampingan 3 bulan.'],
                // status per angkatan, urut
                'plan' => ['dievaluasi', 'dievaluasi', 'dievaluasi', 'dievaluasi', 'selesai', 'registrasi', 'disetujui', 'disetujui', 'diajukan', 'diajukan', 'draft', 'draft'],
                'first_start' => '2026-08-18', 'next_start' => '2027-01-12', 'cap' => 40, 'reg_want' => 34,
                'venues' => ['Hotel Bahari Ancol, Pademangan', 'Gedung Serbaguna Kelapa Gading'],
                'eos' => [['CV Bahari Event Nusantara', 'Jl. RE Martadinata No. 18, Tanjung Priok', '021-4301234', 'Fikri Ramadhan (EO Bahari)', 'fikri@bahari.eo.pluto-demo.id']],
                'costs' => [['akomodasi', 'program', 22000000], ['konsumsi', 'program', 16000000], ['jasa_eo', 'program', 12000000], ['narasumber', 'internal', 12000000], ['transport', 'program', 4000000]],
                'payer' => 'sudin', 'funding' => 'apbd', 'spk' => 'SPK 112/Sudin-Dik-JU/VIII/2026', 'pks' => 'PKS 019/Sudin-Dik-JU/2026', 'payer_name' => 'BPKD Provinsi DKI Jakarta (Jakarta Utara)',
            ],
            'bengkulu' => [
                'prov' => ['17', 'Bengkulu', -3.79, 102.26],
                'kabs' => [
                    ['17.71', 'kota', 'Kota Bengkulu', -3.8004, 102.2655, [['Ratu Agung', '01', -3.7956, 102.2592], ['Gading Cempaka', '02', -3.8200, 102.2900]]],
                    ['17.02', 'kabupaten', 'Kabupaten Rejang Lebong', -3.4700, 102.5200, [['Curup', '01', -3.4700, 102.5200]]],
                    ['17.03', 'kabupaten', 'Kabupaten Bengkulu Utara', -3.4400, 102.1900, [['Arga Makmur', '01', -3.4400, 102.1900]]],
                    ['17.01', 'kabupaten', 'Kabupaten Bengkulu Selatan', -4.4600, 102.9000, [['Kota Manna', '01', -4.4600, 102.9000]]],
                    ['17.05', 'kabupaten', 'Kabupaten Seluma', -4.0600, 102.5500, [['Seluma', '01', -4.0600, 102.5500]]],
                    ['17.04', 'kabupaten', 'Kabupaten Kaur', -4.8200, 103.3700, [['Kaur Selatan', '01', -4.8200, 103.3700]]],
                    ['17.06', 'kabupaten', 'Kabupaten Mukomuko', -2.5800, 101.1100, [['Kota Mukomuko', '01', -2.5800, 101.1100]]],
                    ['17.07', 'kabupaten', 'Kabupaten Lebong', -3.1500, 102.2400, [['Tubei', '01', -3.1500, 102.2400]]],
                    ['17.08', 'kabupaten', 'Kabupaten Kepahiang', -3.6500, 102.5800, [['Kepahiang', '01', -3.6500, 102.5800]]],
                    ['17.09', 'kabupaten', 'Kabupaten Bengkulu Tengah', -3.7200, 102.3600, [['Karang Tinggi', '01', -3.7200, 102.3600]]],
                ],
                'npsn' => '9117', 'mail' => 'guru-bengkulu.pluto-demo.id', 'code' => 'BKL26',
                'levels' => ['sd', 'smp', 'sma', 'smk', 'sd'], 'per_school' => 6,
                'names' => ['sd' => ['SD Negeri 1 %s', 'SD Negeri 2 %s'], 'smp' => ['SMP Negeri 1 %s'], 'sma' => ['SMA Negeri 1 %s'], 'smk' => ['SMK Negeri 1 %s']],
                'first' => ['Rahmat', 'Yeni', 'Herman', 'Sumarni', 'Edi', 'Rosmala', 'Zulkifli', 'Desmawati', 'Syafrudin', 'Erlina', 'Darmawan', 'Nurlela', 'Firdaus', 'Yusnani', 'Iskandar',
                    'Marlina', 'Jonaidi', 'Elvi', 'Rusdi', 'Maryati', 'Hasan', 'Leni', 'Sahrul', 'Novita', 'Amran', 'Rita', 'Kurnia', 'Eka', 'Suherman', 'Wati', 'Fauzan', 'Gustina'],
                'last' => ['Effendi', 'Yanto', 'Hasibuan', 'Sopian', 'Kartini', 'Sahputra', 'Herawati', 'Zainal', 'Junaidi', 'Asmara', 'Rosidi', 'Pasaribu', 'Fitriani', 'Harahap', 'Bastari',
                    'Mardiana', 'Syahril', 'Ramli', 'Sulastri', 'Usman', 'Anwar', 'Hamidah'],
                'subjects' => ['Matematika', 'Bahasa Indonesia', 'IPAS', 'Pendidikan Pancasila', 'Bahasa Inggris', 'Fisika', 'Kimia', 'Biologi', 'Informatika', 'Muatan Lokal Bengkulu'],
                'program' => ['PGP-BKL-2026', 'Pelatihan Guru Pluto Provinsi Bengkulu 2026/2027', 800, 11, '1430000000', 'Program provinsi: satu angkatan per kabupaten/kota (dua di Kota Bengkulu), prioritas SMA/SMK, pendampingan 3 bulan.'],
                'plan' => ['dievaluasi', 'dievaluasi', 'dievaluasi', 'dievaluasi', 'selesai', 'berlangsung', 'registrasi', 'disetujui', 'disetujui', 'diajukan', 'draft'],
                'first_start' => '2026-08-11', 'next_start' => '2027-01-19', 'cap' => 40, 'reg_want' => 28,
                'venues' => ['Hotel Raflesia Pantai Panjang, Kota Bengkulu', 'Aula Dinas Dikbud Provinsi Bengkulu'],
                'eos' => [['CV Raflesia Organizer', 'Jl. Pariwisata No. 9, Pantai Panjang, Kota Bengkulu', '0736-21345', 'Dewi Anggraini (EO Raflesia)', 'dewi@raflesia.eo.pluto-demo.id'],
                    ['PT Bumi Rafflesia Kreatif', 'Jl. S. Parman No. 44, Kota Bengkulu', '0736-27788', 'Rio Saputra (EO Bumi Rafflesia)', 'rio@bumirafflesia.eo.pluto-demo.id']],
                'costs' => [['akomodasi', 'program', 54000000], ['konsumsi', 'program', 15000000], ['jasa_eo', 'program', 12500000], ['narasumber', 'internal', 12000000], ['transport', 'program', 18500000]],
                'payer' => 'disdik_prov', 'funding' => 'apbd', 'spk' => 'SPK 044/Dikbud-BKL/VIII/2026', 'pks' => 'PKS 021/Dikbud-BKL/2026', 'payer_name' => 'BPKD Provinsi Bengkulu',
            ],
        ];
    }

    private function pilots(): void
    {
        foreach ($this->pilotConfigs() as $key => $c) {
            $this->pilot($key, $c);
        }
    }

    private function pilot(string $key, array $c): void
    {
        $v = 'Kemendagri (demo) 2026';
        [$pc, $pn, $plat, $plng] = $c['prov'];
        $prov = Region::create(['code' => $pc, 'type' => 'provinsi', 'name' => $pn, 'source_version' => $v, 'center_lat' => $plat, 'center_lng' => $plng]);
        $kabs = [];
        $kecs = [];
        foreach ($c['kabs'] as [$kc, $kt, $kn, $klat, $klng, $list]) {
            $kab = Region::create(['code' => $kc, 'parent_id' => $prov->id, 'type' => $kt, 'name' => $kn, 'source_version' => $v, 'center_lat' => $klat, 'center_lng' => $klng]);
            $kabs[$kc] = $kab;
            foreach ($list as [$n, $code, $lat, $lng]) {
                $kecs[$n] = Region::create(['code' => $kc.'.'.$code, 'parent_id' => $kab->id, 'type' => 'kecamatan', 'name' => $n, 'source_version' => $v, 'center_lat' => $lat, 'center_lng' => $lng]);
            }
        }
        $first = array_values($kabs)[0];
        $org = fn ($type, $name, $region, $extra = []) => Organization::create(['type' => $type, 'name' => $name, 'region_id' => $region?->id, 'status' => 'aktif'] + $extra);
        if ($key === 'jakut') {
            $orgs = [
                'pemprov' => $org('pemda', 'Pemerintah Provinsi DKI Jakarta', $prov),
                'disdik_prov' => $org('dinas_provinsi', 'Dinas Pendidikan Provinsi DKI Jakarta', $prov),
                'pemkab' => $org('pemda', 'Pemerintah Kota Administrasi Jakarta Utara', $first),
                'sudin' => $org('dinas_kabkota', 'Suku Dinas Pendidikan Wilayah I Jakarta Utara', $first, ['address' => 'Jl. Laksamana Yos Sudarso No. 27, Tanjung Priok', 'contact_name' => 'Seksi PTK', 'contact_email' => 'ptk@sudindik-ju.pluto-demo.id']),
                'kkg' => $org('kkg', 'KKG Gugus 2 Koja', $first),
            ];
        } else {
            $orgs = [
                'pemprov' => $org('pemda', 'Pemerintah Provinsi Bengkulu', $prov),
                'disdik_prov' => $org('dinas_provinsi', 'Dinas Pendidikan dan Kebudayaan Provinsi Bengkulu', $prov, ['address' => 'Jl. Batanghari No. 2, Padang Harapan, Kota Bengkulu', 'contact_name' => 'Bidang GTK', 'contact_email' => 'gtk@dikbud.bengkuluprov.pluto-demo.id']),
                'pemkab' => $org('pemda', 'Pemerintah Kota Bengkulu', $first),
                'disdik_kab' => $org('dinas_kabkota', 'Dinas Pendidikan dan Kebudayaan Kota Bengkulu', $first, ['address' => 'Jl. Basuki Rahmat No. 1, Kota Bengkulu']),
                'disdik_rl' => $org('dinas_kabkota', 'Dinas Pendidikan Kabupaten Rejang Lebong', $kabs['17.02']),
                'mgmp' => $org('kkg', 'MGMP Matematika SMA Provinsi Bengkulu', $prov),
            ];
        }
        foreach ($c['eos'] as $i => [$n, $addr, $phone]) {
            $orgs['eo'.$i] = $org('event_organizer', $n, $first, ['address' => $addr, 'contact_name' => 'Tim Operasional', 'contact_phone' => $phone]);
        }

        // Sekolah
        $schools = [];
        $byKec = [];
        $seq = 1;
        $i = 0;
        foreach ($kecs as $n => $kec) {
            $used = [];
            foreach ($c['levels'] as $lvl) {
                $tpl = $c['names'][$lvl];
                $k = count(array_filter($used, fn ($x) => $x === $lvl));
                $used[] = $lvl;
                $name = sprintf($tpl[$k % count($tpl)], $n).($k >= count($tpl) ? ' (Filial)' : '');
                $i++;
                $loc = $i % 11 === 0 ? 'none' : ($i % 19 === 0 ? 'pending' : 'verified');
                $s = School::create([
                    'npsn' => $c['npsn'].str_pad((string) $seq++, 4, '0', STR_PAD_LEFT), 'region_id' => $kec->id, 'name' => $name, 'level' => $lvl,
                    'ownership' => str_contains($name, 'Islam') ? 'swasta' : 'negeri', 'address' => 'Jl. Pendidikan No. '.mt_rand(1, 120).', '.$n, 'village' => 'Kel. '.$n,
                    'principal_name' => $c['first'][mt_rand(0, count($c['first']) - 1)].' '.$c['last'][mt_rand(0, count($c['last']) - 1)].', M.Pd.',
                    'teacher_count' => mt_rand(14, 60), 'student_count' => mt_rand(220, 1100), 'counts_as_of' => '2026-07-15',
                    'lat' => $loc === 'none' ? null : round($kec->center_lat + mt_rand(-150, 150) / 10000, 7), 'lng' => $loc === 'none' ? null : round($kec->center_lng + mt_rand(-150, 150) / 10000, 7),
                    'location_status' => $loc, 'location_source' => $loc === 'none' ? null : ($loc === 'pending' ? 'usulan sekolah' : 'verifikasi lapangan'),
                    'location_accuracy' => $loc === 'verified' ? mt_rand(5, 40) : null, 'location_verified_at' => $loc === 'verified' ? now()->subMonths(3) : null,
                    'source' => 'Dapodik (demo)', 'status' => 'terverifikasi', 'verified_at' => now()->subMonths(4), 'is_demo' => true,
                ]);
                $schools[] = $s;
                $byKec[$n][] = $s;
            }
        }

        // Guru
        $teachers = [];
        $usedMail = [];
        foreach ($schools as $s) {
            for ($j = 0; $j < $c['per_school']; $j++) {
                do {
                    $f = $c['first'][mt_rand(0, count($c['first']) - 1)];
                    $l = $c['last'][mt_rand(0, count($c['last']) - 1)];
                    $slug = strtolower($f.'.'.$l);
                    $k = $slug.(isset($usedMail[$slug]) ? $usedMail[$slug] + 1 : '');
                } while (isset($usedMail[$k]));
                $usedMail[$slug] = ($usedMail[$slug] ?? 0) + 1;
                $usedMail[$k] = 1;
                $subj = in_array($s->level, ['sma', 'smk'], true) || mt_rand(0, 2) ? $c['subjects'][mt_rand(0, count($c['subjects']) - 1)] : 'Guru Kelas';
                $teachers[] = $this->teacher("$f $l, S.Pd.", "$k@{$c['mail']}", $s, '2018-07-16', $subj);
            }
        }
        $this->deviceRows($schools);

        // Program dan workshop
        [$pcode, $pname, $target, $targetW, $budget, $desc] = $c['program'];
        $program = Program::create([
            'organization_id' => $orgs[$c['payer']]->id, 'code' => $pcode, 'name' => $pname, 'year' => 2026, 'region_id' => $key === 'jakut' ? $first->id : $prov->id,
            'levels' => ['sd', 'smp', 'sma', 'smk'], 'target_teachers' => $target, 'target_workshops' => $targetW, 'budget' => $budget,
            'period_start' => '2026-07-01', 'period_end' => '2027-06-30', 'timezone' => self::TZ, 'status' => 'aktif', 'description' => $desc,
        ]);
        $plan = MembershipPlan::where('code', 'workshop')->first();
        $ins = Instructor::orderBy('id')->get()->all();
        $order = ['draft', 'diajukan', 'disetujui', 'registrasi', 'berlangsung', 'selesai', 'dievaluasi'];
        $kecNames = array_keys($kecs);
        $ti = 0;
        $cohortBefore = count($this->teachers['cohort'] ?? []);
        $workshops = [];
        $done = 0;
        $later = 0;
        foreach ($c['plan'] as $idx => $status) {
            $no = $idx + 1;
            $kn = $kecNames[$idx % count($kecNames)];
            if (in_array($status, ['dievaluasi', 'selesai'], true)) {
                $start = CarbonImmutable::parse($c['first_start'], self::TZ)->addDays($done++ * 14);
            } elseif ($status === 'berlangsung') {
                $start = $this->today->subDay();
            } elseif ($status === 'registrasi') {
                $start = $this->today->addDays(16);
            } else {
                $start = CarbonImmutable::parse($c['next_start'], self::TZ)->addDays($later++ * 14);
            }
            $start = $start->setTime(8, 0);
            $end = $start->addDays(2)->setTime(16, 0);
            $eo = $orgs['eo'.($idx % count($c['eos']))];
            $w = Workshop::create([
                'program_id' => $program->id, 'code' => $c['code'].'-'.str_pad((string) $no, 2, '0', STR_PAD_LEFT), 'batch_no' => $no, 'name' => "Workshop Pluto Angkatan $no · Kec. $kn",
                'organizer_id' => $eo->id, 'venue_name' => $c['venues'][$idx % count($c['venues'])], 'region_id' => $kecs[$kn]->id, 'start_at' => $start->utc(), 'end_at' => $end->utc(), 'timezone' => self::TZ,
                'capacity' => $c['cap'], 'jp' => 32, 'method' => 'luring', 'fee' => 0, 'plan_id' => $plan->id, 'mentoring_months' => 3, 'status' => $status,
                'registration_token' => Str::random(24), 'registration_closes_at' => $start->subDays(3)->setTime(23, 59)->utc(),
                'policy_locked_at' => in_array($status, ['berlangsung', 'selesai', 'dievaluasi'], true) ? $start->utc() : null,
                'reconciled_at' => $status === 'dievaluasi' ? $end->addDays(7)->utc() : null,
            ]);
            $prev = null;
            foreach (array_slice($order, 0, array_search($status, $order, true) + 1) as $st) {
                WorkshopStatusLog::create(['workshop_id' => $w->id, 'from' => $prev, 'to' => $st, 'actor_id' => $this->program->id, 'created_at' => now()]);
                $prev = $st;
            }
            $sessions = [];
            foreach ([[0, 8, 12, 6, 'Pembukaan & desain pembelajaran'], [0, 13, 16, 5, 'Pluto Studio: membuat materi'], [1, 8, 12, 6, 'IFP & Pluto Player di kelas'],
                [1, 13, 16, 5, 'Pluto Kelas: asesmen & rubrik'], [2, 8, 12, 6, 'Microteaching'], [2, 13, 16, 4, 'Rencana tindak lanjut & penutupan']] as $si => [$d, $h1, $h2, $jp, $title]) {
                $sessions[] = WorkshopSession::create(['workshop_id' => $w->id, 'title' => $title, 'starts_at' => $start->addDays($d)->setTime($h1, 0)->utc(), 'ends_at' => $start->addDays($d)->setTime($h2, 0)->utc(),
                    'jp' => $jp, 'instructor_id' => $ins[$si % count($ins)]->id, 'room' => 'Ruang '.chr(65 + $si % 2)]);
            }
            $isDone = in_array($status, ['selesai', 'dievaluasi'], true);
            foreach ($c['costs'] as [$comp, $fund, $amt]) {
                WorkshopCost::create(['workshop_id' => $w->id, 'component' => $comp, 'funding' => $fund, 'planned_amount' => $amt,
                    'actual_amount' => $isDone ? $amt - mt_rand(0, 20) * 50000 : null, 'status' => $isDone ? 'disetujui' : 'draft']);
            }
            $want = match (true) { $isDone, $status === 'berlangsung' => $c['cap'], $status === 'registrasi' => $c['reg_want'], default => 0 };
            $list = [];
            for ($j = 0; $j < $want && isset($teachers[$ti]); $j++) {
                $list[] = $teachers[$ti++];
            }
            $this->participants($w, $list, $sessions, $status, $no);
            $workshops[] = $w;
        }
        $cohort = array_slice($this->teachers['cohort'] ?? [], $cohortBefore);

        // Kontrak, kursi, tagihan
        $svc = app(Memberships::class);
        $bill = app(Billing::class);
        $payer = $orgs[$c['payer']];
        $m = $svc->create(['plan_id' => $plan->id, 'payer_org_id' => $payer->id, 'funding_source' => $c['funding'], 'period_start' => '2026-08-01', 'months' => 12,
            'seat_limit' => $target, 'workshop_id' => null, 'notes' => 'Akses 12 bulan pasca-workshop untuk seluruh angkatan '.$pname.'.'], $this->finance);
        $svc->activate($m, $this->finance, $c['spk']);
        foreach ($cohort as $u) {
            DB::table('membership_seats')->insert(['membership_id' => $m->id, 'user_id' => $u->id, 'valid_from' => $u->getAttribute('demo_workshop_end')->toDateString(),
                'valid_to' => $m->period_end->toDateString(), 'actor_id' => $this->program->id, 'created_at' => now(), 'updated_at' => now()]);
        }
        $items = fn ($desc, $price) => [['description' => $desc, 'quantity' => 1, 'months' => 1, 'unit_price' => $price, 'discount' => 0, 'tax_rate' => config('hub.tax_rate', 11)]];
        $head = ['membership_id' => $m->id, 'payer_org_id' => $payer->id, 'payer_name' => $payer->name, 'billing_address' => $payer->address, 'funding_source' => $c['funding']];
        $third = (string) intdiv((int) $budget, 3);
        $t1 = $bill->create($head + ['period_start' => '2026-08-01', 'period_end' => '2026-10-31', 'notes' => 'Termin 1'], $items('Termin 1: workshop angkatan awal & akses Pluto', $third), $this->finance);
        $bill->issue($t1, $this->finance, 30);
        $p1 = $bill->record(['external_ref' => 'SP2D-'.$c['code'].'-0915', 'method' => 'transfer', 'amount' => $t1->fresh()->total, 'paid_at' => now()->subDays(55), 'payer_name' => $c['payer_name']], $this->finance);
        $bill->verifyAndAllocate($p1, [$t1->id => (string) $t1->fresh()->total], $this->finance);
        $t2 = $bill->create($head + ['period_start' => '2026-11-01', 'period_end' => '2027-01-31', 'notes' => 'Termin 2'], $items('Termin 2: workshop lanjutan & pendampingan', $third), $this->finance);
        $bill->issue($t2, $this->finance, 30);
        if ($key === 'jakut') {
            // Termin 2 lewat jatuh tempo (memicu status terlambat dan alert penagihan)
            $t2->forceFill(['issued_at' => now()->subDays(45), 'due_at' => now()->subDays(15)->toDateString()])->save();
            Carbon::setTestNow();
            $bill->markOverdue();
        } else {
            // Bukti transfer sebagian, menunggu verifikasi keuangan
            $bill->record(['external_ref' => 'TRF-'.$c['code'].'-1210', 'method' => 'transfer', 'amount' => '250000000', 'paid_at' => now()->subDays(3), 'payer_name' => $c['payer_name']], $this->finance);
        }
        $bill->create($head + ['period_start' => '2027-02-01', 'period_end' => '2027-06-30', 'notes' => 'Termin 3 (draft)'], $items('Termin 3: angkatan terakhir', (string) ((int) $budget - 2 * (int) $third)), $this->finance);
        DataSharingAgreement::create(['organization_id' => $payer->id, 'number' => $c['pks'], 'purpose' => 'Monitoring dan evaluasi '.$pname,
            'allowed_fields' => ['agregat sekolah', 'nama guru', 'status workshop', 'kelas aktivitas'], 'retention_months' => 24, 'effective_from' => '2026-07-01', 'effective_to' => '2027-12-31', 'status' => 'aktif']);
        foreach (KpiDefinition::all() as $def) {
            if ($def->default_target !== null) {
                KpiTarget::create(['kpi_id' => $def->id, 'program_id' => $program->id, 'region_id' => null, 'period' => '2026/2027', 'value' => $def->default_target, 'version' => 1]);
            }
        }

        // Pejabat (nama fiktif) dan Event Organizer
        $mk = function (string $name, string $email, string $orgKey, string $role, string $title, array $scopes) use ($orgs) {
            $u = $this->user($name, $email, 'pemerintah', 'pejabat', $orgs[$orgKey]->id, true);
            $a = GovernmentAssignment::create(['user_id' => $u->id, 'organization_id' => $orgs[$orgKey]->id, 'role_code' => $role, 'position_title' => $title,
                'valid_from' => '2026-07-01', 'valid_to' => '2027-06-30', 'status' => 'aktif', 'approved_by' => $this->admin->id, 'approved_at' => now()->subMonths(5),
                'approval_ref' => 'Surat Kuasa Akses Data No. '.mt_rand(100, 999).'/2026']);
            foreach ($scopes as $s) {
                GovernmentAccessScope::create(['assignment_id' => $a->id] + $s);
            }
            return $u;
        };
        foreach ($c['eos'] as $i => $eo) {
            $this->user($eo[3], $eo[4], 'eo', 'eo', $orgs['eo'.$i]->id);
        }
        if ($key === 'jakut') {
            $ju = $first;
            $mk('Drs. H. Syahrul Anwar (Gubernur)', 'gubernur@jakartaprov.pluto-demo.id', 'pemprov', 'gubernur', 'Gubernur DKI Jakarta', [['region_id' => $prov->id, 'permission' => 'aggregate']]);
            $mk('Ir. Rahmat Hidayat, M.Si. (Wali Kota)', 'walikota@jakut.pluto-demo.id', 'pemkab', 'bupati', 'Wali Kota Administrasi Jakarta Utara', [['region_id' => $ju->id, 'permission' => 'aggregate'], ['region_id' => $ju->id, 'permission' => 'export']]);
            $mk('Dra. Hj. Nurlaela, M.Pd. (Kasudin)', 'kasudin@jakut.pluto-demo.id', 'sudin', 'dinas_kabkota', 'Kepala Suku Dinas Pendidikan Wilayah I Jakarta Utara', [
                ['region_id' => $ju->id, 'permission' => 'detail'], ['region_id' => $ju->id, 'permission' => 'followup'], ['region_id' => $ju->id, 'permission' => 'export']]);
            $peng = $mk('Bambang Wiyono, M.Pd. (Pengawas)', 'pengawas.koja@jakut.pluto-demo.id', 'sudin', 'pengawas', 'Pengawas Sekolah Wilayah Koja–Cilincing', [
                ['region_id' => $kecs['Koja']->id, 'permission' => 'detail'], ['region_id' => $kecs['Cilincing']->id, 'permission' => 'detail'],
                ['region_id' => $kecs['Koja']->id, 'permission' => 'followup'], ['region_id' => $kecs['Cilincing']->id, 'permission' => 'followup']]);
            $ks = $byKec['Koja'][0];
            $mk('Siti Maryam, S.Pd., M.M. (Kepala Sekolah)', 'kepsek.koja01@jakut.pluto-demo.id', 'sudin', 'kepala_sekolah', 'Kepala '.$ks->name, [['school_id' => $ks->id, 'permission' => 'detail'], ['school_id' => $ks->id, 'permission' => 'followup']]);
            $taskSchool = $byKec['Cilincing'][2];
            $reqKec = $kecs['Penjaringan'];
        } else {
            $kota = $kabs['17.71'];
            $mk('Dr. H. Arman Syafril (Gubernur)', 'gubernur@bengkuluprov.pluto-demo.id', 'pemprov', 'gubernur', 'Gubernur Bengkulu', [['region_id' => $prov->id, 'permission' => 'aggregate'], ['region_id' => $prov->id, 'permission' => 'export']]);
            $mk('Drs. Syaiful Bahri, M.Pd. (Kadisdikbud Prov)', 'kadisdik@bengkuluprov.pluto-demo.id', 'disdik_prov', 'dinas_provinsi', 'Kepala Dinas Pendidikan dan Kebudayaan Provinsi Bengkulu', [
                ['region_id' => $prov->id, 'education_level' => 'sma', 'permission' => 'detail'], ['region_id' => $prov->id, 'education_level' => 'smk', 'permission' => 'detail'],
                ['region_id' => $prov->id, 'permission' => 'aggregate'], ['region_id' => $prov->id, 'permission' => 'followup'], ['region_id' => $prov->id, 'permission' => 'export']]);
            $mk('Hj. Fitriani, S.E. (Wali Kota)', 'walikota@kotabengkulu.pluto-demo.id', 'pemkab', 'bupati', 'Wali Kota Bengkulu', [['region_id' => $kota->id, 'permission' => 'aggregate']]);
            $mk('Herwan Saputra, M.Pd. (Disdikbud Kota)', 'disdik@kotabengkulu.pluto-demo.id', 'disdik_kab', 'dinas_kabkota', 'Kabid GTK Disdikbud Kota Bengkulu', [
                ['region_id' => $kota->id, 'education_level' => 'sd', 'permission' => 'detail'], ['region_id' => $kota->id, 'education_level' => 'smp', 'permission' => 'detail'],
                ['region_id' => $kota->id, 'permission' => 'aggregate'], ['region_id' => $kota->id, 'permission' => 'followup']]);
            $peng = $mk('Zulkarnain, M.Pd. (Pengawas)', 'pengawas.curup@bengkuluprov.pluto-demo.id', 'disdik_prov', 'pengawas', 'Pengawas SMA/SMK Wilayah Rejang Lebong', [
                ['region_id' => $kecs['Curup']->id, 'permission' => 'detail'], ['region_id' => $kecs['Curup']->id, 'permission' => 'followup']]);
            $ks = collect($byKec['Ratu Agung'])->firstWhere('level', 'sma');
            $mk('Yusnani, M.Pd. (Kepala Sekolah)', 'kepsek.sma1ratuagung@bengkuluprov.pluto-demo.id', 'disdik_prov', 'kepala_sekolah', 'Kepala '.$ks->name, [['school_id' => $ks->id, 'permission' => 'detail'], ['school_id' => $ks->id, 'permission' => 'followup']]);
            $taskSchool = collect($byKec['Curup'])->firstWhere('level', 'smk');
            $reqKec = $kecs['Kepahiang'];
        }

        // Tindak lanjut, tiket, usulan sekolah
        $t = FollowUpTask::create(['category' => 'pendampingan', 'title' => 'Pendampingan guru yang belum aktif setelah workshop', 'school_id' => $taskSchool->id, 'region_id' => $taskSchool->region_id,
            'program_id' => $program->id, 'assigned_to' => $peng->id, 'created_by' => $this->program->id, 'due_at' => $this->today->addDays(4)->toDateString(), 'priority' => 'tinggi', 'status' => 'assigned']);
        TaskLog::create(['task_id' => $t->id, 'actor_id' => $this->program->id, 'from' => null, 'to' => 'assigned', 'note' => 'Ditugaskan ke pengawas wilayah', 'created_at' => now()->subDays(2)]);
        $support = User::where('email', 'dukungan@pluto-demo.id')->first();
        $t2 = FollowUpTask::create(['category' => 'teknis', 'title' => 'IFP belum terpasang Pluto Player', 'school_id' => $schools[3]->id, 'region_id' => $schools[3]->region_id,
            'program_id' => $program->id, 'assigned_to' => $support->id, 'created_by' => $support->id, 'due_at' => $this->today->addDays(1)->toDateString(), 'priority' => 'sedang', 'status' => 'in_progress']);
        TaskLog::create(['task_id' => $t2->id, 'actor_id' => $support->id, 'from' => 'assigned', 'to' => 'in_progress', 'note' => 'Teknisi dijadwalkan', 'created_at' => now()->subDay()]);
        $g = $cohort[0] ?? $teachers[0];
        $tk = SupportTicket::create(['number' => 'TKT-2026-'.($key === 'jakut' ? '0101' : '0201'), 'user_id' => $g->id, 'school_id' => $g->getAttribute('demo_school')->id, 'category' => 'teknis',
            'subject' => $key === 'jakut' ? 'Materi tidak muncul di IFP kelas 5' : 'Lupa kata sandi akun Pluto Studio', 'priority' => 'sedang', 'sla_due_at' => now()->addHours(16), 'assigned_to' => $support->id, 'status' => 'open']);
        TicketMessage::create(['ticket_id' => $tk->id, 'author_id' => $g->id, 'body' => $key === 'jakut' ? 'Materi yang saya kirim dari Studio kemarin belum muncul di IFP ruang kelas 5.' : 'Saya tidak bisa masuk ke Pluto Studio setelah ganti ponsel.']);
        SchoolRequest::create(['npsn' => $c['npsn'].'9901', 'name' => $key === 'jakut' ? 'SD Swasta Bina Bahari' : 'SMA Swasta Tunas Bangsa Kepahiang', 'level' => $key === 'jakut' ? 'sd' : 'sma',
            'region_id' => $reqKec->id, 'address' => 'Jl. Melati No. 3', 'requested_by' => $teachers[count($teachers) - 1]->id, 'status' => 'menunggu', 'notes' => 'Diajukan saat registrasi workshop']);
        $s = collect($schools)->firstWhere('location_status', 'pending');
        if ($s) {
            DB::table('school_location_changes')->insert(['school_id' => $s->id, 'old_lat' => null, 'old_lng' => null, 'new_lat' => $s->lat, 'new_lng' => $s->lng, 'old_status' => 'none', 'new_status' => 'pending',
                'source' => 'usulan sekolah', 'reason' => 'Operator sekolah mengusulkan titik dari ponsel', 'actor_id' => $teachers[0]->id, 'created_at' => now()->subDays(1)]);
        }
    }
}
