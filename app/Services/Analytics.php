<?php

namespace App\Services;

use App\Models\ActivityEvent;
use App\Models\Assessment;
use App\Models\KpiActual;
use App\Models\KpiDefinition;
use App\Models\KpiTarget;
use App\Models\LearningContent;
use App\Models\Membership;
use App\Models\PlayerDevice;
use App\Models\Program;
use App\Models\Region;
use App\Models\SchoolDevice;
use App\Models\UserDailyStatistic;
use App\Models\Workshop;
use App\Models\WorkshopParticipant;
use App\Support\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Bab 10 (klasifikasi aktivitas) dan Bab 13 (KPI). Denominator nol → N/A. Cohort peserta dipisahkan dari seluruh pengguna wilayah. */
class Analytics
{
    public const CLASSES = [
        'sangat_aktif' => 'Sangat aktif', 'aktif' => 'Aktif', 'kurang_aktif' => 'Kurang aktif', 'tidak_aktif' => 'Tidak aktif',
        'dormant' => 'Dormant', 'login_saja' => 'Login saja', 'belum_login' => 'Belum pernah login', 'belum_sinkron' => 'Data belum sinkron',
    ];

    public function __construct(public Scope $scope, public ?Program $program = null) {}

    /** Query peserta cohort (status duduk) dalam scope & program. */
    public function cohortQuery(string $perm = 'aggregate')
    {
        $q = WorkshopParticipant::query()->whereIn('workshop_participants.status', Workshops::SEATED)
            ->whereIn('workshop_participants.workshop_id', Workshop::select('id')->where('status', '!=', 'batal')->when($this->program, fn ($x) => $x->where('program_id', $this->program->id)));
        $pids = $this->scope->programIds($perm);
        if ($pids !== null) {
            $q->whereIn('workshop_participants.workshop_id', Workshop::select('id')->whereIn('program_id', $pids ?: [0]));
        }
        return $this->scope->bySchoolColumn($q, $perm, 'workshop_participants.school_id', 'workshop_participants.workshop_id');
    }

    public function cohortUserIds(): array
    {
        return $this->cohortQuery()->distinct()->pluck('workshop_participants.user_id')->map(fn ($x) => (int) $x)->all();
    }

    /** ACT-07: klasifikasi per pengguna untuk jendela 30 hari yang berakhir pada $ref. */
    public static function classify(array $userIds, ?string $ref = null): array
    {
        if (! $userIds) {
            return [];
        }
        $cfg = Settings::get('activity');
        $ref = Carbon::parse($ref ?? now()->timezone(Telemetry::tz())->toDateString());
        $from = $ref->copy()->subDays($cfg['window_days'] - 1)->toDateString();
        $days = [];
        $last = [];
        $logins = [];
        foreach (array_chunk($userIds, 1000) as $chunk) {
            foreach (UserDailyStatistic::whereIn('user_id', $chunk)->where('local_date', '>=', $from)->where('local_date', '<=', $ref->toDateString())->where('meaningful_count', '>', 0)
                ->groupBy('user_id')->select('user_id', DB::raw('COUNT(*) as d'))->get() as $r) {
                $days[$r->user_id] = (int) $r->d;
            }
            foreach (UserDailyStatistic::whereIn('user_id', $chunk)->where('meaningful_count', '>', 0)->where('local_date', '<=', $ref->toDateString())->groupBy('user_id')->select('user_id', DB::raw('MAX(local_date) as m'))->get() as $r) {
                $last[$r->user_id] = $r->m;
            }
            foreach (UserDailyStatistic::whereIn('user_id', $chunk)->where('login_count', '>', 0)->groupBy('user_id')->select('user_id', DB::raw('COUNT(*) as c'))->get() as $r) {
                $logins[$r->user_id] = (int) $r->c;
            }
        }
        // Data belum sinkron: perangkat sekolah guru belum sinkron > 72 jam (jangan simpulkan tidak aktif).
        $stale = [];
        $staleSchools = PlayerDevice::where('status', 'aktif')->whereNotNull('school_id')->where(fn ($q) => $q->whereNull('last_sync_at')->orWhere('last_sync_at', '<', now()->subHours(72)))->pluck('school_id')->unique()->all();
        if ($staleSchools) {
            foreach (DB::table('teacher_school_histories')->whereIn('user_id', $userIds)->whereNull('valid_to')->whereIn('school_id', $staleSchools)->pluck('user_id') as $u) {
                $stale[$u] = true;
            }
        }
        $out = [];
        foreach ($userIds as $u) {
            $d = $days[$u] ?? 0;
            if ($d >= $cfg['very_active_days']) {
                $c = 'sangat_aktif';
            } elseif ($d >= $cfg['active_days']) {
                $c = 'aktif';
            } elseif ($d >= $cfg['low_days']) {
                $c = 'kurang_aktif';
            } elseif (! isset($last[$u]) && ! isset($logins[$u])) {
                $c = isset($stale[$u]) ? 'belum_sinkron' : 'belum_login';
            } elseif (! isset($last[$u])) {
                $c = isset($stale[$u]) ? 'belum_sinkron' : 'login_saja';
            } elseif (isset($stale[$u])) {
                $c = 'belum_sinkron';
            } elseif (Carbon::parse($last[$u])->lt($ref->copy()->subDays($cfg['dormant_days']))) {
                $c = 'dormant';
            } else {
                $c = 'tidak_aktif';
            }
            $out[$u] = ['class' => $c, 'days' => $d, 'last_active' => $last[$u] ?? null];
        }
        return $out;
    }

    private static function ratio(?float $num, ?float $den): ?float
    {
        if ($den === null || $num === null || $den <= 0) {
            return null;
        }
        return round($num / $den * 100, 1);
    }

    private function activeSeatUsers(array $ids, string $date): array
    {
        if (! $ids) {
            return [];
        }
        return DB::table('membership_seats')->join('memberships', 'memberships.id', '=', 'membership_seats.membership_id')
            ->whereIn('memberships.status', ['active', 'trial'])->whereIn('membership_seats.user_id', $ids)
            ->where('membership_seats.valid_from', '<=', $date)->where('membership_seats.valid_to', '>=', $date)
            ->distinct()->pluck('membership_seats.user_id')->map(fn ($x) => (int) $x)->all();
    }

    /** Cakupan target: target program hanya berlaku bila scope mencakup seluruh wilayah program. */
    private function targetDenominator(string $field): ?float
    {
        if (! $this->program) {
            $sum = Program::where('status', '!=', 'batal')->when($this->scope->programIds() !== null, fn ($q) => $q->whereIn('id', $this->scope->programIds() ?: [0]))->sum($field);
            return $this->scope->all ? (float) $sum : null;
        }
        if ($this->scope->all) {
            return (float) $this->program->{$field};
        }
        $programRegions = Region::descendantIds([$this->program->region_id]);
        foreach ($this->scope->rowsFor('aggregate') as $r) {
            if ($r['regions'] && ! $r['level'] && ! array_diff($programRegions, $r['regions'])) {
                return (float) $this->program->{$field};
            }
        }
        return null;
    }

    /** Hitung seluruh KPI. */
    public function kpis(bool $internal = false): array
    {
        $today = now()->timezone(Telemetry::tz())->toDateString();
        $cohort = $this->cohortQuery();
        $ids = $this->cohortUserIds();
        $nUnique = count($ids);

        $wq = Workshop::query()->where('status', '!=', 'batal')->when($this->program, fn ($q) => $q->where('program_id', $this->program->id));
        $pids = $this->scope->programIds();
        if ($pids !== null) {
            $wq->whereIn('program_id', $pids ?: [0]);
        }
        $planned = $this->program ? max($this->program->target_workshops, (clone $wq)->count()) : (clone $wq)->count();
        $done = (clone $wq)->whereIn('status', ['selesai', 'dievaluasi'])->count();

        $trained = (clone $cohort)->whereIn('workshop_participants.status', ['attended', 'completed'])->distinct()->count('workshop_participants.user_id');
        $finishedW = (clone $wq)->whereIn('status', ['selesai', 'dievaluasi'])->pluck('id');
        $confirmedFinished = (clone $cohort)->whereIn('workshop_participants.workshop_id', $finishedW)->count();
        $completed = (clone $cohort)->whereIn('workshop_participants.workshop_id', $finishedW)->where('workshop_participants.status', 'completed')->count();

        $pIds = (clone $cohort)->pluck('workshop_participants.id');
        $posts = Assessment::whereIn('participant_id', $pIds)->where('type', 'post')->get()->groupBy('participant_id')->map(fn ($g) => $g->sortByDesc('score')->first());
        $pol = Settings::get('pass_policy');
        $assessed = $posts->count();
        $passed = $posts->filter(fn ($a) => $a->score >= $pol['post_min'])->count();
        $pres = Assessment::whereIn('participant_id', $pIds)->where('type', 'pre')->orderBy('attempt')->get()->groupBy('participant_id')->map->first();
        $gains = [];
        foreach ($posts as $pid => $post) {
            $pre = $pres[$pid] ?? null;
            if ($pre && $pre->form_version === $post->form_version) {
                $gains[] = $post->score - $pre->score;
            }
        }

        $activated = $ids ? UserDailyStatistic::whereIn('user_id', $ids)->where('login_count', '>', 0)->distinct()->count('user_id') : 0;
        $eligible = $this->activeSeatUsers($ids, $today);
        $mauFrom = Carbon::parse($today)->subDays(29)->toDateString();
        $mau = $eligible ? UserDailyStatistic::whereIn('user_id', $eligible)->where('local_date', '>=', $mauFrom)->where('meaningful_count', '>', 0)->distinct()->count('user_id') : 0;

        $producers = $ids ? LearningContent::whereIn('creator_id', $ids)->where('excluded', false)->whereIn('status', ['validated', 'published'])
            ->groupBy('creator_id')->havingRaw('COUNT(*) >= 2')->select('creator_id')->get()->count() : 0;
        $adopters = $ids ? ActivityEvent::whereIn('user_id', $ids)->whereIn('type', ['CLASS_CREATED', 'PLAYER_SESSION_COMPLETED'])->distinct()->count('user_id') : 0;

        $schools = (clone $cohort)->whereNotNull('workshop_participants.school_id')->distinct()->pluck('workshop_participants.school_id');
        $withIfp = SchoolDevice::whereIn('school_id', $schools)->where('is_ifp', true)->where('status', 'aktif')->distinct()->pluck('school_id');
        $ifpUsed = $withIfp->isEmpty() ? 0 : ActivityEvent::whereIn('school_id', $withIfp)->where('type', 'PLAYER_SESSION_COMPLETED')->where('local_date', '>=', $mauFrom)
            ->whereIn('device_id', PlayerDevice::select('id')->where('verified_ifp', true))->distinct()->count('school_id');

        $ret = [];
        foreach ([90, 180] as $days) {
            $eligibleRet = (clone $cohort)->join('workshops as wr', 'wr.id', '=', 'workshop_participants.workshop_id')
                ->where('wr.end_at', '<=', now()->subDays($days))->select('workshop_participants.user_id', 'wr.end_at')->get()->unique('user_id');
            $activeRet = 0;
            foreach ($eligibleRet as $r) {
                $end = Carbon::parse($r->end_at)->timezone(Telemetry::tz());
                $a = $end->copy()->addDays($days - 29)->toDateString();
                $b = $end->copy()->addDays($days)->toDateString();
                if (UserDailyStatistic::where('user_id', $r->user_id)->whereBetween('local_date', [$a, $b])->where('meaningful_count', '>', 0)->exists()) {
                    $activeRet++;
                }
            }
            $ret[$days] = [$activeRet, $eligibleRet->count()];
        }

        $rows = [
            'realisasi_workshop' => [$done, $planned],
            'cakupan_guru' => [$trained, $this->targetDenominator('target_teachers')],
            'penyelesaian' => [$completed, $confirmedFinished],
            'kelulusan' => [$passed, $assessed],
            'peningkatan_nilai' => [$gains ? round(array_sum($gains) / count($gains), 1) : null, count($gains), 'avg'],
            'aktivasi_akun' => [$activated, $nUnique],
            'mau' => [$mau, count($eligible)],
            'produksi_materi' => [$producers, $nUnique],
            'adopsi_kelas' => [$adopters, $nUnique],
            'pemanfaatan_ifp' => [$ifpUsed, $withIfp->count()],
            'retensi_90' => $ret[90],
            'retensi_180' => $ret[180],
        ];
        if ($internal) {
            $due = Membership::where('period_end', '<', now()->addDays(30))->whereIn('status', ['active', 'expired'])->get();
            $renewed = Membership::whereIn('renewed_from_id', $due->pluck('id'))->whereNotIn('status', ['cancelled'])->distinct()->count('renewed_from_id');
            $rows['renewal'] = [$renewed, $due->count()];
        }

        $defs = KpiDefinition::orderBy('sort')->get()->keyBy('code');
        $out = [];
        foreach ($rows as $code => $r) {
            $def = $defs[$code] ?? null;
            if (! $def || (! $internal && ! $def->government_visible)) {
                continue;
            }
            $isAvg = ($r[2] ?? null) === 'avg';
            $value = $isAvg ? ($r[1] > 0 ? $r[0] : null) : self::ratio($r[0], $r[1]);
            $target = $this->program ? KpiTarget::where('kpi_id', $def->id)->where('program_id', $this->program->id)->whereNull('region_id')->orderByDesc('version')->value('value') : null;
            $target = $target ?? $def->default_target;
            $out[] = [
                'code' => $code, 'name' => $def->name, 'unit' => $def->unit, 'formula_version' => $def->formula_version,
                'numerator_label' => $def->numerator, 'denominator_label' => $def->denominator,
                'numerator' => $isAvg ? null : $r[0], 'denominator' => $isAvg ? $r[1] : $r[1],
                'value' => $value, 'na' => $value === null, 'target' => $target,
                'met' => $value === null || $target === null ? null : $value >= $target,
            ];
        }
        return $out;
    }

    /** Simpan aktual KPI (snapshot dapat direproduksi). */
    public function persist(array $kpis, string $period): void
    {
        if (! $this->program) {
            return;
        }
        $defs = KpiDefinition::pluck('id', 'code');
        foreach ($kpis as $k) {
            KpiActual::create(['kpi_id' => $defs[$k['code']], 'program_id' => $this->program->id, 'period' => $period, 'numerator' => $k['numerator'], 'denominator' => $k['denominator'],
                'value' => $k['value'], 'formula_version' => $k['formula_version'], 'calculated_at' => now()]);
        }
    }

    /** NFR-03: kesegaran data. */
    public static function freshness(): array
    {
        $staleDevices = PlayerDevice::where('status', 'aktif')->where(fn ($q) => $q->whereNull('last_sync_at')->orWhere('last_sync_at', '<', now()->subHours(72)))->count();
        return [
            'last_event_received' => ActivityEvent::max('received_at'),
            'last_aggregated' => UserDailyStatistic::max('updated_at'),
            'devices_total' => PlayerDevice::where('status', 'aktif')->count(),
            'devices_stale' => $staleDevices,
            'dead_letters' => \App\Models\DeadLetter::where('status', 'gagal')->count(),
            'generated_at' => now()->toIso8601String(),
        ];
    }

    public function classDistribution(): array
    {
        $cls = self::classify($this->cohortUserIds());
        $dist = array_fill_keys(array_keys(self::CLASSES), 0);
        foreach ($cls as $c) {
            $dist[$c['class']]++;
        }
        return $dist;
    }
}
