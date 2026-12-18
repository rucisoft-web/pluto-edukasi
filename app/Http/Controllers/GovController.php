<?php

namespace App\Http\Controllers;

use App\Models\ActivityEvent;
use App\Models\Alert;
use App\Models\AuditLog;
use App\Models\FollowUpTask;
use App\Models\LearningContent;
use App\Models\PlayerDevice;
use App\Models\Program;
use App\Models\Region;
use App\Models\School;
use App\Models\SchoolDevice;
use App\Models\User;
use App\Models\Workshop;
use App\Models\WorkshopParticipant;
use App\Services\Analytics;
use App\Services\Crm;
use App\Services\MapData;
use App\Services\Workshops;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Government Portal (Bab 12) — dipakai oleh SPA /pemerintah (sesi) dan API v1 /government/* (token).
 * Scope selalu diturunkan di server; default deny; tidak menampilkan margin PT SEN atau data murid individual.
 */
class GovController extends Controller
{
    private function program(Request $r): ?Program
    {
        $allowed = $this->scope()->programIds();
        if ($r->filled('program_id')) {
            $p = Program::findOrFail($r->integer('program_id'));
            if ($allowed !== null && ! in_array($p->id, $allowed, true)) {
                abort(403, 'Program di luar kewenangan Anda.');
            }
            return $p;
        }
        return $this->programQuery()->where('status', 'aktif')->orderByDesc('year')->orderBy('id')->first();
    }

    /** Program yang boleh dipilih: dibatasi scope program, lalu wilayah program harus terkait wilayah kewenangan. */
    private function programQuery()
    {
        $allowed = $this->scope()->programIds();
        $regions = $allowed === null ? $this->scope()->relatedRegionIds() : null;
        return Program::query()->when($allowed !== null, fn ($q) => $q->whereIn('id', $allowed ?: [0]))
            ->when($regions !== null, fn ($q) => $q->where(fn ($x) => $x->whereIn('region_id', $regions ?: [0])->orWhereNull('region_id')));
    }

    private function needs(string $perm): void
    {
        if (! $this->scope()->has($perm)) {
            AuditLog::record('akses_ditolak', ['Gov', $perm], null, ['path' => request()->path()], $this->me());
            abort(403, 'Kewenangan Anda tidak mencakup data ini.');
        }
    }

    public function dashboard(Request $r)
    {
        $this->needs('aggregate');
        $sc = $this->scope();
        $program = $this->program($r);
        $key = 'gov-dash:'.$sc->hash().':'.($program?->id ?? 0).':'.(int) (ActivityEvent::max('id') ?? 0);
        return Cache::remember($key, 600, function () use ($sc, $program) {
            $an = new Analytics($sc, $program);
            $schools = $sc->schools(School::query(), 'aggregate');
            $byKec = $sc->bySchoolColumn(WorkshopParticipant::query()->whereIn('workshop_participants.status', Workshops::SEATED)
                ->when($program, fn ($q) => $q->whereIn('workshop_participants.workshop_id', Workshop::select('id')->where('program_id', $program->id))), 'aggregate', 'workshop_participants.school_id', 'workshop_participants.workshop_id')
                ->join('schools', 'schools.id', '=', 'workshop_participants.school_id')->join('regions', 'regions.id', '=', 'schools.region_id')
                ->groupBy('regions.id', 'regions.name')->select('regions.id', 'regions.name', DB::raw('COUNT(DISTINCT workshop_participants.user_id) teachers'), DB::raw('COUNT(DISTINCT schools.id) schools'))->orderBy('regions.name')->get();
            $from = now()->subDays(29)->toDateString();
            $activeByKec = $sc->bySchoolColumn(ActivityEvent::query()->where('meaningful', true)->whereNotNull('user_id')->where('local_date', '>=', $from), 'aggregate', 'activity_events.school_id')
                ->join('schools', 'schools.id', '=', 'activity_events.school_id')->groupBy('schools.region_id')->select('schools.region_id', DB::raw('COUNT(DISTINCT activity_events.user_id) n'))->pluck('n', 'region_id');
            return [
                'program' => $program?->only(['id', 'code', 'name', 'year', 'target_teachers', 'target_workshops', 'period_start', 'period_end']),
                'programs' => $this->programQuery()->orderByDesc('year')->orderBy('id')->get(['id', 'code', 'name']),
                'kpis' => $an->kpis(false),
                'classes' => $an->classDistribution(),
                'counts' => ['schools' => (clone $schools)->count(), 'schools_participating' => $byKec->sum('schools'), 'teachers' => count($an->cohortUserIds()),
                    'ifp' => SchoolDevice::whereIn('school_id', (clone $schools)->select('id'))->where('is_ifp', true)->where('status', 'aktif')->count(),
                    'contents' => $sc->bySchoolColumn(LearningContent::query()->where('excluded', false), 'aggregate')->count(),
                    'workshops_done' => Workshop::whereIn('status', ['selesai', 'dievaluasi'])->when($program, fn ($q) => $q->where('program_id', $program->id))->count(),
                    'workshops_planned' => $program?->target_workshops],
                'by_region' => $byKec->map(fn ($x) => ['id' => $x->id, 'name' => $x->name, 'teachers' => (int) $x->teachers, 'schools' => (int) $x->schools, 'active_30' => (int) ($activeByKec[$x->id] ?? 0),
                    'pct' => $x->teachers ? round(($activeByKec[$x->id] ?? 0) / $x->teachers * 100, 1) : null])->values()->all(),
                'freshness' => Analytics::freshness(),
                'definitions_note' => 'Denominator nol ditampilkan N/A. Cohort peserta dipisahkan dari seluruh guru wilayah. Login tidak sama dengan hasil belajar.',
            ];
        }) + ['scope' => $sc->describe(), 'can' => ['detail' => $sc->has('detail'), 'followup' => $sc->has('followup'), 'export' => $sc->has('export')]];
    }

    public function maps(Request $r)
    {
        $this->needs('aggregate');
        $bbox = $r->filled('bbox') ? array_map('floatval', explode(',', $r->query('bbox'))) : null;
        if ($bbox && count($bbox) !== 4) {
            abort(422, 'bbox harus minLng,minLat,maxLng,maxLat.');
        }
        $data = (new MapData($this->scope()))->clustered($r->only(['region_id', 'level', 'program_id', 'layer', 'ifp_only']), $bbox, (int) $r->query('zoom', 10));
        $data['detail_link'] = $this->scope()->has('detail');
        return $data;
    }

    public function regions()
    {
        $this->needs('aggregate');
        $roots = $this->scope()->rootRegionIds();
        $ids = Region::descendantIds($roots);
        return ['data' => Region::whereIn('id', $ids)->whereIn('type', ['provinsi', 'kabupaten', 'kota', 'kecamatan'])->orderBy('code')->get(['id', 'name', 'type', 'parent_id', 'center_lat', 'center_lng'])];
    }

    public function schools(Request $r)
    {
        $this->needs('aggregate');
        $q = $this->scope()->schools(School::query()->with('region:id,name'), 'aggregate');
        if ($r->filled('q')) {
            $q->where(fn ($x) => $x->where('npsn', $r->query('q'))->orWhere('name', 'like', '%'.$r->query('q').'%'));
        }
        if ($r->filled('region_id')) {
            $q->whereIn('region_id', Region::descendantIds([$r->integer('region_id')]));
        }
        if ($r->filled('level')) {
            $q->where('level', $r->query('level'));
        }
        $from = now()->subDays(29)->toDateString();
        return $this->page($q->orderBy('name'), $r, fn ($s) => ['id' => $s->id, 'npsn' => $s->npsn, 'name' => $s->name, 'level' => $s->level, 'kecamatan' => $s->region?->name,
            'participants' => WorkshopParticipant::where('school_id', $s->id)->whereIn('status', Workshops::SEATED)->distinct()->count('user_id'),
            'active_30' => ActivityEvent::where('school_id', $s->id)->where('meaningful', true)->where('local_date', '>=', $from)->whereNotNull('user_id')->distinct()->count('user_id'),
            'contents' => LearningContent::where('school_id', $s->id)->where('excluded', false)->count(),
            'ifp' => SchoolDevice::where('school_id', $s->id)->where('is_ifp', true)->where('status', 'aktif')->count(),
            'mapped' => $s->location_status === 'verified', 'detail' => $this->scope()->canSchool($s->id, 'detail')]);
    }

    public function school(int $id)
    {
        $sc = $this->scope();
        if (! $sc->canSchool($id, 'aggregate')) {
            AuditLog::record('akses_ditolak', ['School', $id], null, ['path' => request()->path()], $this->me());
            abort(404, 'Data tidak ditemukan.'); // tidak membocorkan keberadaan sekolah di luar scope
        }
        $s = School::with('region')->findOrFail($id);
        $detail = $sc->canSchool($id, 'detail');
        $from = now()->subDays(29)->toDateString();
        $out = ['school' => $s->only(['id', 'npsn', 'name', 'level', 'ownership', 'address', 'principal_name', 'teacher_count', 'student_count', 'counts_as_of']) + ['kecamatan' => $s->region?->name, 'mapped' => $s->location_status === 'verified', 'lat' => $s->location_status === 'verified' ? $s->lat : null, 'lng' => $s->location_status === 'verified' ? $s->lng : null],
            'stats' => ['participants' => WorkshopParticipant::where('school_id', $s->id)->whereIn('status', Workshops::SEATED)->distinct()->count('user_id'),
                'active_30' => ActivityEvent::where('school_id', $s->id)->where('meaningful', true)->where('local_date', '>=', $from)->whereNotNull('user_id')->distinct()->count('user_id'),
                'contents' => LearningContent::where('school_id', $s->id)->where('excluded', false)->count(), 'ifp' => SchoolDevice::where('school_id', $s->id)->where('is_ifp', true)->where('status', 'aktif')->count(),
                'ifp_sessions_30' => ActivityEvent::where('school_id', $s->id)->where('type', 'PLAYER_SESSION_COMPLETED')->where('local_date', '>=', $from)->whereIn('device_id', PlayerDevice::select('id')->where('verified_ifp', true))->count(),
                'last_sync' => PlayerDevice::where('school_id', $s->id)->max('last_sync_at')],
            'detail' => $detail];
        if ($detail) {
            $ps = WorkshopParticipant::with('user:id,name', 'workshop:id,code')->where('school_id', $s->id)->whereIn('status', Workshops::SEATED)->get();
            $cls = Analytics::classify($ps->pluck('user_id')->unique()->values()->all());
            $out['teachers'] = $ps->unique('user_id')->map(fn ($p) => ['id' => $p->user_id, 'name' => $p->user->name, 'workshop' => $p->workshop->code, 'status' => Workshops::P_STATUSES[$p->status],
                'activity' => Analytics::CLASSES[$cls[$p->user_id]['class'] ?? 'belum_login'], 'last_active' => $cls[$p->user_id]['last_active'] ?? null])->values();
            $out['tasks'] = FollowUpTask::with('assignee:id,name')->where('school_id', $s->id)->latest()->limit(20)->get(['id', 'title', 'status', 'due_at', 'assigned_to']);
            AuditLog::record('akses_detail_sekolah', $s, null, ['pejabat' => $this->me()->roleLabel()], $this->me()); // GOV-04 audit akses
        }
        return $out;
    }

    /** GET /government/teachers — hanya untuk scope detail (pembinaan), PII minimal. */
    public function teachers(Request $r)
    {
        $this->needs('detail');
        $sc = $this->scope();
        $q = $sc->bySchoolColumn(WorkshopParticipant::query()->with('user:id,name', 'school:id,name,npsn', 'workshop:id,code')->whereIn('status', Workshops::SEATED), 'detail', 'school_id', 'workshop_id');
        if ($r->filled('school_id')) {
            $q->where('school_id', $r->integer('school_id'));
        }
        if ($r->filled('q')) {
            $q->whereHas('user', fn ($x) => $x->where('name', 'like', '%'.$r->query('q').'%'));
        }
        $res = $this->page($q->orderBy('school_id'), $r, null, 50);
        $cls = Analytics::classify(collect($res['data'])->pluck('user_id')->unique()->values()->all());
        $filter = $r->query('activity');
        $res['data'] = collect($res['data'])->map(fn ($p) => ['user_id' => $p->user_id, 'name' => $p->user->name, 'school' => $p->school?->name, 'npsn' => $p->school?->npsn, 'workshop' => $p->workshop->code,
            'status' => Workshops::P_STATUSES[$p->status], 'activity' => $cls[$p->user_id]['class'] ?? 'belum_login', 'active_days_30' => $cls[$p->user_id]['days'] ?? 0, 'last_active' => $cls[$p->user_id]['last_active'] ?? null])
            ->when($filter, fn ($c) => $c->where('activity', $filter))->values();
        AuditLog::record('akses_daftar_guru', ['Gov', 'teachers'], null, ['filter' => $r->only(['school_id', 'q', 'activity']), 'baris' => count($res['data'])], $this->me());
        return $res;
    }

    public function followUps(Request $r)
    {
        $this->needs('followup');
        $q = $this->scope()->bySchoolColumn(FollowUpTask::query()->with('school:id,name', 'assignee:id,name'), 'followup', 'school_id', null, 'program_id');
        if ($r->filled('status')) {
            $q->whereIn('status', explode(',', $r->query('status')));
        }
        $alerts = $this->scope()->bySchoolColumn(Alert::query()->with('school:id,name')->whereIn('status', ['divalidasi', 'perlu_evaluasi']), 'followup', 'school_id', null, 'program_id')->latest()->limit(100)->get();
        $uids = $alerts->where('object_type', 'user')->pluck('object_id');
        $names = User::whereIn('id', $uids)->pluck('name', 'id');
        return $this->page($q->orderBy('due_at'), $r) + ['alerts' => $alerts->map(fn ($a) => $a->only(['id', 'rule', 'status', 'school_id', 'details', 'created_at']) + ['school' => $a->school?->name, 'object_name' => $names[$a->object_id] ?? null, 'rule_label' => Crm::RULES[$a->rule] ?? $a->rule])];
    }

    /** POST /government/follow-ups — alert, assignee, due_at; validasi policy. */
    public function createFollowUp(Request $r)
    {
        $this->needs('followup');
        $d = $r->validate(['alert_id' => 'nullable|exists:alerts,id', 'school_id' => 'required_without:alert_id|nullable|exists:schools,id', 'title' => 'required|max:200',
            'assigned_to' => 'required|exists:users,id', 'due_at' => 'required|date|after_or_equal:today', 'priority' => 'nullable|in:tinggi,sedang,rendah']);
        if (! empty($d['alert_id'])) {
            $a = Alert::findOrFail($d['alert_id']);
            if (! $a->school_id || ! $this->scope()->canSchool($a->school_id, 'followup')) {
                abort(403, 'Alert di luar kewenangan Anda.');
            }
        }
        return response()->json(app(Crm::class)->createTask($d + ['category' => 'pembinaan'], $this->me(), $this->scope()), 201);
    }

    public function moveFollowUp(Request $r, int $id)
    {
        $t = $this->scope()->bySchoolColumn(FollowUpTask::query(), 'followup', 'school_id', null, 'program_id')->findOrFail($id);
        $d = $r->validate(['to' => 'required|string', 'note' => 'nullable|max:1000', 'evidence' => 'nullable|max:2000', 'result' => 'nullable|max:2000']);
        return app(Crm::class)->moveTask($t, $d['to'], $d['note'] ?? null, $d['evidence'] ?? null, $d['result'] ?? null, $this->me());
    }

    public function assignees(Request $r)
    {
        $this->needs('followup');
        $sid = $r->integer('school_id');
        if ($sid && ! $this->scope()->canSchool($sid, 'followup')) {
            abort(403);
        }
        $users = User::where('kind', 'pemerintah')->where('status', 'aktif')->get()->filter(fn ($u) => $u->activeAssignments()->exists() && (! $sid || \App\Services\Scope::for($u)->canSchool($sid, 'followup')));
        return ['data' => $users->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'label' => $u->roleLabel()])->values()];
    }
}
