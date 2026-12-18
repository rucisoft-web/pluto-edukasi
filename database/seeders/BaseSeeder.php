<?php

namespace Database\Seeders;

use App\Models\KpiDefinition;
use App\Models\MembershipPlan;
use App\Models\Organization;
use Illuminate\Database\Seeder;

/** Data referensi wajib (bukan demo): definisi KPI, paket layanan awal, organisasi PT SEN. */
class BaseSeeder extends Seeder
{
    public const KPIS = [
        ['realisasi_workshop', 'Realisasi workshop', '%', 'Workshop berstatus selesai/dievaluasi', 'Workshop direncanakan (tidak batal)', 100],
        ['cakupan_guru', 'Cakupan guru terlatih', '%', 'Guru unik yang menuntaskan workshop (hadir sampai selesai)', 'Target guru program', 100],
        ['penyelesaian', 'Penyelesaian workshop', '%', 'Peserta lulus/selesai', 'Peserta terkonfirmasi pada workshop yang sudah selesai', 90],
        ['kelulusan', 'Kelulusan post-test', '%', 'Peserta dengan post-test ≥ ambang', 'Peserta yang mengikuti post-test', 85],
        ['peningkatan_nilai', 'Peningkatan nilai pre/post', 'poin', 'Rata-rata (post − pre) pasangan versi soal sama', 'Jumlah pasangan valid', 20],
        ['aktivasi_akun', 'Aktivasi akun pasca-workshop', '%', 'Guru cohort yang login ≥ 1 kali setelah workshop', 'Guru unik cohort', 90],
        ['mau', 'Guru aktif bulanan (MAU)', '%', 'Guru dengan aktivitas bermakna 30 hari terakhir', 'Guru dengan seat aktif', 60],
        ['produksi_materi', 'Guru memproduksi materi', '%', 'Guru cohort yang membuat ≥ 1 materi (non-uji)', 'Guru unik cohort', 70],
        ['adopsi_kelas', 'Adopsi Pluto Kelas', '%', 'Guru cohort yang membuat kelas/asesmen', 'Guru unik cohort', 50],
        ['pemanfaatan_ifp', 'Pemanfaatan IFP', '%', 'Sekolah dengan sesi pemutaran di IFP terverifikasi 30 hari', 'Sekolah cohort yang memiliki IFP aktif', 70],
        ['retensi_90', 'Retensi H+90', '%', 'Guru aktif bermakna pada hari 61–90 pasca-workshop', 'Guru cohort yang sudah melewati H+90', 50],
        ['retensi_180', 'Retensi H+180', '%', 'Guru aktif bermakna pada hari 151–180 pasca-workshop', 'Guru cohort yang sudah melewati H+180', 40],
        ['renewal', 'Perpanjangan kontrak', '%', 'Kontrak yang diperpanjang', 'Kontrak yang berakhir dalam periode', 70],
    ];

    public function run(): void
    {
        foreach (self::KPIS as $i => [$code, $name, $unit, $num, $den, $target]) {
            KpiDefinition::updateOrCreate(['code' => $code], ['name' => $name, 'unit' => $unit, 'numerator' => $num, 'denominator' => $den,
                'default_target' => $target, 'government_visible' => $code !== 'renewal', 'sort' => $i + 1, 'formula_version' => '1']);
        }
        $plans = [
            ['individual', 'Individual Teacher', 'individual', 100000, 1, 1, ['studio', 'player', 'kelas', 'marketplace'], 50],
            ['institusi', 'Paket Institusi Sekolah', 'school', 85000, 12, 20, ['studio', 'player', 'kelas', 'marketplace'], 50],
            ['program_pemda', 'Paket Program Pemerintah Daerah', 'government', 75000, 12, 50, ['studio', 'player', 'kelas', 'marketplace', 'pendampingan'], 50],
            ['workshop', 'Akses Pasca-Workshop 12 Bulan', 'workshop', 75000, 12, 1, ['studio', 'player', 'kelas', 'marketplace', 'pendampingan'], 50],
            ['trial', 'Trial 14 hari', 'trial', 0, 1, 1, ['studio', 'player'], 5],
        ];
        foreach ($plans as [$code, $name, $type, $price, $months, $seats, $features, $ai]) {
            MembershipPlan::firstOrCreate(['code' => $code, 'version' => 1], ['name' => $name, 'type' => $type, 'price' => $price, 'duration_months' => $months,
                'default_seats' => $seats, 'features' => $features, 'ai_quota' => $ai, 'effective_from' => '2026-01-01', 'active' => true]);
        }
        Organization::firstOrCreate(['type' => 'pt_sen'], ['name' => 'PT SEN', 'address' => 'Bandung', 'status' => 'aktif']);
    }
}
