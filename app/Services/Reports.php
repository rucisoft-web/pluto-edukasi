<?php

namespace App\Services;

use App\Models\ActivityEvent;
use App\Models\AuditLog;
use App\Models\FollowUpTask;
use App\Models\Invoice;
use App\Models\LearningContent;
use App\Models\Membership;
use App\Models\Program;
use App\Models\ReportSnapshot;
use App\Models\School;
use App\Models\SchoolDevice;
use App\Models\User;
use App\Models\Workshop;
use App\Models\WorkshopParticipant;
use App\Support\Money;
use App\Support\Perm;
use App\Support\Xlsx;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Bab 13: laporan PDF/XLSX dengan snapshot yang dapat direproduksi (periode, versi data, scope). */
class Reports
{
    public const TYPES = [
        'ringkasan' => ['Ringkasan eksekutif (gubernur/bupati)', 'aggregate'],
        'program' => ['Program dan angkatan', 'aggregate'],
        'sekolah' => ['Rekap sekolah', 'aggregate'],
        'peserta' => ['Daftar peserta (PII minimal)', 'detail'],
        'asesmen' => ['Asesmen pre/post', 'aggregate'],
        'aktivitas' => ['Aktivitas & klasifikasi', 'aggregate'],
        'materi' => ['Produktivitas materi', 'aggregate'],
        'ifp' => ['Pemanfaatan IFP', 'aggregate'],
        'tindak_lanjut' => ['Tindak lanjut pendampingan', 'followup'],
        'evaluasi' => ['Evaluasi H+30/60/90/180/365', 'aggregate'],
        'piutang' => ['Piutang & jatuh tempo (internal)', 'finance'],
        'pendapatan' => ['Pendapatan kontraktual, MRR/ARR (internal)', 'finance'],
    ];

    public function request(User $u, string $type, string $format, array $params): ReportSnapshot
    {
        if (! isset(self::TYPES[$type])) {
            abort(422, 'Jenis laporan tidak dikenal.');
        }
        $scope = Scope::for($u);
        $need = self::TYPES[$type][1];
        if ($need === 'finance') {
            if (! Perm::can($u, 'report.finance')) {
                abort(403, 'Laporan keuangan hanya untuk internal berwenang.');
            }
        } elseif (! $scope->has($need) || ($u->isGov() && ! $scope->has('export'))) {
            abort(403, 'Scope Anda tidak mengizinkan laporan/ekspor ini.');
        }
        if (! in_array($format, ['xlsx', 'pdf'], true)) {
            abort(422, 'Format harus xlsx atau pdf.');
        }
        $snap = ReportSnapshot::create([
            'uuid' => (string) Str::uuid(), 'user_id' => $u->id, 'type' => $type, 'format' => $format, 'scope_hash' => $scope->hash(), 'scope' => $scope->describe(),
            'params' => $params, 'period_from' => $params['from'] ?? null, 'period_to' => $params['to'] ?? null, 'status' => 'antre',
        ]);
        AuditLog::record('laporan_diminta', $snap, null, ['jenis' => $type, 'format' => $format, 'scope' => $snap->scope_hash], $u);
        dispatch(new \App\Jobs\GenerateReport($snap->id));
        return $snap;
    }

    public function generate(ReportSnapshot $snap): void
    {
        $snap->forceFill(['status' => 'proses'])->save();
        try {
            $u = User::findOrFail($snap->user_id);
            $data = $this->build($snap->type, Scope::for($u), $snap->params ?? [], $u);
            $dir = 'reports/'.now()->format('Y/m');
            Storage::disk('local')->makeDirectory($dir);
            $key = $dir.'/'.$snap->uuid.'.'.$snap->format;
            $path = Storage::disk('local')->path($key);
            $version = 'ev'.(ActivityEvent::max('id') ?? 0).'-'.now()->format('YmdHis');
            if ($snap->format === 'xlsx') {
                $sheets = ['Info' => [['Laporan', $data['title']], ['Periode', ($snap->period_from?->toDateString() ?? '-').' s.d. '.($snap->period_to?->toDateString() ?? '-')],
                    ['Scope', implode('; ', array_column($snap->scope, 'text'))], ['Versi data', $version], ['Dibuat', now()->timezone('Asia/Jakarta')->format('d-m-Y H:i').' WIB'], ['Catatan', $data['note'] ?? '']]];
                Xlsx::write($path, $sheets + $data['sheets']);
            } else {
                $html = view('reports.pdf', ['snap' => $snap, 'data' => $data, 'version' => $version, 'user' => $u])->render();
                $o = new Options;
                $o->set('isRemoteEnabled', false);
                $o->set('defaultFont', 'DejaVu Sans');
                $pdf = new Dompdf($o);
                $pdf->loadHtml($html);
                $pdf->setPaper('A4', 'landscape');
                $pdf->render();
                file_put_contents($path, $pdf->output());
            }
            $snap->forceFill(['status' => 'selesai', 'file_key' => $key, 'data_version' => $version, 'completed_at' => now()])->save();
        } catch (\Throwable $e) {
            report($e);
            $snap->forceFill(['status' => 'gagal', 'error' => mb_substr($e->getMessage(), 0, 500)])->save();
        }
    }

    /** Bangun isi laporan; semua query lewat Scope (GOV-03). */
    public function build(string $type, Scope $scope, array $p, User $u): array
    {
        $program = ! empty($p['program_id']) ? Program::find($p['program_id']) : null;
        if ($program && $scope->programIds() !== null && ! in_array($program->id, $scope->programIds(), true)) {
            abort(403, 'Program di luar scope.');
        }
        $an = new Analytics($scope, $program);
        $kpiRows = fn () => array_merge([['KPI', 'Pembilang', 'Penyebut', 'Nilai', 'Target', 'Status', 'Versi rumus']], array_map(fn ($k) => [
            $k['name'], $k['numerator'] ?? '-', $k['denominator'] ?? '-', $k['na'] ? 'N/A' : $k['value'].($k['unit'] === '%' ? '%' : ' '.$k['unit']), $k['target'] ?? '-',
            $k['met'] === null ? '-' : ($k['met'] ? 'Tercapai' : 'Belum'), $k['formula_version'],
        ], $an->kpis($u->isInternal())));
        $schools = fn (string $perm = 'aggregate') => $scope->schools(School::query()->with('region'), $perm)->orderBy('name');

        switch ($type) {
            case 'ringkasan':
                $dist = $an->classDistribution();
                return ['title' => 'Ringkasan eksekutif'.($program ? ' · '.$program->name : ''), 'note' => 'Agregat; tidak memuat data pribadi guru atau murid. Login tidak sama dengan hasil belajar.',
                    'sheets' => ['KPI' => $kpiRows(), 'Klasifikasi aktivitas' => array_merge([['Kelas', 'Jumlah guru']], array_map(fn ($k, $v) => [Analytics::CLASSES[$k], $v], array_keys($dist), $dist))]];
            case 'program':
                $rows = [['Kode', 'Angkatan', 'Status', 'Mulai', 'Selesai', 'Kapasitas', 'Terkonfirmasi', 'Lulus/selesai']];
                $wq = Workshop::with('program')->orderBy('start_at')->when($program, fn ($q) => $q->where('program_id', $program->id));
                if ($scope->programIds() !== null) {
                    $wq->whereIn('program_id', $scope->programIds() ?: [0]);
                }
                foreach ($wq->get() as $w) {
                    $pq = $scope->bySchoolColumn(WorkshopParticipant::where('workshop_id', $w->id), 'aggregate', 'school_id', 'workshop_id');
                    $rows[] = [$w->code, $w->name, Workshops::STATUSES[$w->status], $w->start_at->timezone($w->timezone)->format('d-m-Y'), $w->end_at->timezone($w->timezone)->format('d-m-Y'),
                        $w->capacity, (clone $pq)->whereIn('status', Workshops::SEATED)->count(), (clone $pq)->where('status', 'completed')->count()];
                }
                return ['title' => 'Program dan angkatan', 'sheets' => ['Angkatan' => $rows, 'KPI' => $kpiRows()]];
            case 'sekolah':
            case 'ifp':
                $rows = [['NPSN', 'Sekolah', 'Jenjang', 'Kecamatan', 'Peserta', 'Guru aktif 30 hari', 'Materi', 'IFP', 'Sesi IFP 30 hari', 'Lokasi']];
                $from = now()->subDays(29)->toDateString();
                foreach ($schools()->get() as $s) {
                    $ifp = SchoolDevice::where('school_id', $s->id)->where('is_ifp', true)->where('status', 'aktif')->count();
                    if ($type === 'ifp' && ! $ifp) {
                        continue;
                    }
                    $rows[] = [$s->npsn, $s->name, strtoupper($s->level), $s->region?->name, WorkshopParticipant::where('school_id', $s->id)->whereIn('status', Workshops::SEATED)->distinct()->count('user_id'),
                        ActivityEvent::where('school_id', $s->id)->where('meaningful', true)->where('local_date', '>=', $from)->whereNotNull('user_id')->distinct()->count('user_id'),
                        LearningContent::where('school_id', $s->id)->where('excluded', false)->count(), $ifp,
                        ActivityEvent::where('school_id', $s->id)->where('type', 'PLAYER_SESSION_COMPLETED')->where('local_date', '>=', $from)->whereIn('device_id', \App\Models\PlayerDevice::select('id')->where('verified_ifp', true))->count(),
                        $s->location_status === 'verified' ? 'terverifikasi' : 'belum dipetakan'];
                }
                return ['title' => $type === 'ifp' ? 'Pemanfaatan IFP' : 'Rekap sekolah', 'note' => 'Sesi pada perangkat non-IFP tidak dihitung sebagai pemanfaatan IFP.', 'sheets' => ['Sekolah' => $rows]];
            case 'peserta':
                $rows = [['Nama', 'Sekolah', 'NPSN', 'Angkatan', 'Status', 'Kelas aktivitas']];
                $q = $scope->bySchoolColumn(WorkshopParticipant::with('user', 'school', 'workshop')->whereIn('status', Workshops::SEATED), 'detail', 'school_id', 'workshop_id')
                    ->when($program, fn ($x) => $x->whereIn('workshop_id', Workshop::select('id')->where('program_id', $program->id)));
                $list = $q->get();
                $cls = Analytics::classify($list->pluck('user_id')->unique()->values()->all());
                foreach ($list as $p2) {
                    $rows[] = [$p2->user->name, $p2->school?->name, $p2->school?->npsn, $p2->workshop->code, Workshops::P_STATUSES[$p2->status], Analytics::CLASSES[$cls[$p2->user_id]['class'] ?? 'belum_login']];
                }
                return ['title' => 'Daftar peserta', 'note' => 'PII minimal: tanpa email, telepon, NIP, atau nilai individu.', 'sheets' => ['Peserta' => $rows]];
            case 'asesmen':
                $kp = collect($an->kpis())->keyBy('code');
                return ['title' => 'Asesmen', 'note' => 'Peningkatan nilai dihitung hanya pada pasangan pre/post dengan versi soal yang sama.', 'sheets' => ['Asesmen' => [
                    ['Indikator', 'Nilai'], ['Peserta dinilai (post-test)', $kp['kelulusan']['denominator'] ?? 0], ['Lulus', $kp['kelulusan']['numerator'] ?? 0],
                    ['Kelulusan', ($kp['kelulusan']['value'] ?? null) === null ? 'N/A' : $kp['kelulusan']['value'].'%'], ['Pasangan pre/post valid', $kp['peningkatan_nilai']['denominator'] ?? 0],
                    ['Rata-rata peningkatan (poin)', $kp['peningkatan_nilai']['value'] ?? 'N/A']]]];
            case 'aktivitas':
                $dist = $an->classDistribution();
                return ['title' => 'Aktivitas guru', 'note' => 'Klasifikasi 30 hari. Perangkat offline tidak disimpulkan sebagai tidak aktif.', 'sheets' => ['Klasifikasi' => array_merge([['Kelas', 'Jumlah']], array_map(fn ($k, $v) => [Analytics::CLASSES[$k], $v], array_keys($dist), $dist))]];
            case 'materi':
                $rows = [['Mata pelajaran', 'Jenjang', 'Materi', 'Tervalidasi/terbit']];
                $q = $scope->bySchoolColumn(LearningContent::query()->where('excluded', false), 'aggregate');
                foreach ($q->selectRaw("COALESCE(subject,'-') as s, COALESCE(level,'-') as l, COUNT(*) as n, SUM(CASE WHEN status IN ('validated','published') THEN 1 ELSE 0 END) as v")->groupBy('s', 'l')->orderBy('s')->get() as $r) {
                    $rows[] = [$r->s, strtoupper($r->l), (int) $r->n, (int) $r->v];
                }
                return ['title' => 'Produktivitas materi', 'note' => 'Jumlah materi tidak membuktikan kualitas. Revisi tidak menambah jumlah.', 'sheets' => ['Materi' => $rows]];
            case 'tindak_lanjut':
                $rows = [['Judul', 'Kategori', 'Sekolah', 'PIC', 'Jatuh tempo', 'Status']];
                $q = $scope->bySchoolColumn(FollowUpTask::with('school', 'assignee'), $u->isGov() ? 'followup' : 'aggregate', 'school_id', null, 'program_id');
                foreach ($q->orderBy('due_at')->get() as $t) {
                    $rows[] = [$t->title, $t->category, $t->school?->name, $t->assignee?->name, $t->due_at?->format('d-m-Y'), Crm::TASK_STATUSES[$t->status]];
                }
                return ['title' => 'Tindak lanjut', 'sheets' => ['Tugas' => $rows]];
            case 'evaluasi':
                $rows = [['Angkatan', 'Selesai', 'H+', 'Cohort', 'Aktif di jendela', 'Persentase']];
                $wq = Workshop::whereIn('status', ['selesai', 'dievaluasi'])->when($program, fn ($q) => $q->where('program_id', $program->id))->orderBy('end_at');
                if ($scope->programIds() !== null) {
                    $wq->whereIn('program_id', $scope->programIds() ?: [0]);
                }
                foreach ($wq->get() as $w) {
                    $ids = $scope->bySchoolColumn(WorkshopParticipant::where('workshop_id', $w->id)->whereIn('status', Workshops::SEATED), 'aggregate', 'school_id', 'workshop_id')->pluck('user_id')->all();
                    foreach ([30, 60, 90, 180, 365] as $h) {
                        $end = $w->end_at->copy()->timezone(Telemetry::tz());
                        if ($end->copy()->addDays($h)->isFuture()) {
                            $rows[] = [$w->code, $end->format('d-m-Y'), $h, count($ids), '-', 'belum jatuh tempo'];
                            continue;
                        }
                        $act = $ids ? \App\Models\UserDailyStatistic::whereIn('user_id', $ids)->whereBetween('local_date', [$end->copy()->addDays($h - 29)->toDateString(), $end->copy()->addDays($h)->toDateString()])->where('meaningful_count', '>', 0)->distinct()->count('user_id') : 0;
                        $rows[] = [$w->code, $end->format('d-m-Y'), $h, count($ids), $act, count($ids) ? round($act / count($ids) * 100, 1).'%' : 'N/A'];
                    }
                }
                return ['title' => 'Evaluasi pasca-workshop', 'sheets' => ['Evaluasi' => $rows]];
            case 'piutang':
                $rows = [['Nomor', 'Pembayar', 'Sumber dana', 'Terbit', 'Jatuh tempo', 'Total', 'Dibayar', 'Kredit', 'Saldo', 'Status', 'Umur (hari)']];
                foreach (Invoice::whereIn('status', ['issued', 'partially_paid', 'overdue'])->orderBy('due_at')->get() as $i) {
                    $rows[] = [$i->number, $i->payer_name, $i->funding_source, $i->issued_at?->format('d-m-Y'), $i->due_at?->format('d-m-Y'), (float) $i->total, (float) $i->paid_amount, (float) $i->credit_amount,
                        Billing::balanceCents($i) / 100, Billing::STATUSES[$i->status], $i->due_at && $i->due_at->isPast() ? (int) $i->due_at->diffInDays(now()) : 0];
                }
                return ['title' => 'Piutang dan jatuh tempo', 'note' => 'Internal PT SEN. Tidak untuk dibagikan ke pemerintah.', 'sheets' => ['Piutang' => $rows]];
            case 'pendapatan':
                $mrr = 0;
                $rows = [['Kontrak', 'Paket', 'Sumber dana', 'Periode', 'Seat', 'Tarif/bulan', 'Nilai kontrak', 'Status']];
                foreach (Membership::with('plan')->orderBy('period_start')->get() as $m) {
                    $months = $m->period_start->diffInMonths($m->period_end->copy()->addDay());
                    $val = Money::mul($m->seat_limit, Money::cents($m->price)) * (int) $months;
                    if ($m->status === 'active') {
                        $mrr += Money::mul($m->seat_limit, Money::cents($m->price));
                    }
                    $rows[] = [$m->number, $m->plan->name, $m->funding_source, $m->period_start->format('d-m-Y').' s.d. '.$m->period_end->format('d-m-Y'), $m->seat_limit, (float) $m->price, $val / 100, Memberships::STATUSES[$m->status]];
                }
                $cash = \App\Models\Payment::where('status', 'verified')->get()->sum(fn ($p) => Money::cents($p->amount));
                return ['title' => 'Pendapatan kontraktual', 'note' => 'Pengakuan pendapatan dan pajak memerlukan validasi finance.', 'sheets' => ['Kontrak' => $rows, 'Ringkasan' => [['Indikator', 'Nilai'], ['MRR (kontrak aktif)', $mrr / 100], ['ARR', $mrr * 12 / 100], ['Penerimaan kas terverifikasi', $cash / 100]]]];
        }
        abort(422, 'Jenis laporan tidak dikenal.');
    }
}
