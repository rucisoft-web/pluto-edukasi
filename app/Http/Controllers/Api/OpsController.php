<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityEvent;
use App\Models\Alert;
use App\Models\DeadLetter;
use App\Models\GeocodeRequest;
use App\Models\Invoice;
use App\Models\LearningContent;
use App\Models\Membership;
use App\Models\PlayerDevice;
use App\Models\Program;
use App\Models\School;
use App\Models\SchoolDailyStatistic;
use App\Models\SchoolLocationChange;
use App\Models\SyncLog;
use App\Models\Workshop;
use App\Models\WorkshopParticipant;
use App\Services\Analytics;
use App\Services\Geo;
use App\Services\MapData;
use App\Services\Telemetry;
use App\Services\Workshops;
use App\Support\Perm;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Dashboard nasional internal, GIS, telemetri, materi & IFP. */
class OpsController extends Controller
{
    public function dashboard(Request $r)
    {
        $this->can('workshop.view');
        $u = $this->me();
        $program = $r->filled('program_id') ? Program::find($r->integer('program_id')) : Program::where('status', 'aktif')->orderByDesc('year')->orderBy('id')->first();
        $an = new Analytics($this->scope(), $program);
        $upcoming = Workshop::with('organizer:id,name')->whereIn('status', ['disetujui', 'registrasi', 'berlangsung'])->orderBy('start_at')->limit(6)
            ->withCount(['participants as seated' => fn ($q) => $q->whereIn('status', Workshops::SEATED), 'participants as waitlisted' => fn ($q) => $q->where('status', 'waitlisted')])->get();
        $weeks = [];
        for ($i = 7; $i >= 0; $i--) {
            $s = now()->startOfWeek()->subWeeks($i);
            $weeks[] = ['week' => $s->toDateString(), 'active' => ActivityEvent::where('meaningful', true)->whereNotNull('user_id')->whereBetween('local_date', [$s->toDateString(), $s->copy()->endOfWeek()->toDateString()])->distinct()->count('user_id'),
                'contents' => LearningContent::where('excluded', false)->whereBetween('source_created_at', [$s, $s->copy()->endOfWeek()])->count()];
        }
        $out = [
            'program' => $program?->only(['id', 'code', 'name', 'target_teachers', 'target_workshops']),
            'programs' => Program::orderByDesc('year')->get(['id', 'code', 'name']),
            'kpis' => Perm::can($u, 'kpi.view') ? $an->kpis(Perm::can($u, 'finance.internal')) : [],
            'classes' => $an->classDistribution(),
            'counts' => [
                'schools' => School::count(), 'unmapped' => School::where('location_status', '!=', 'verified')->count(),
                'teachers' => WorkshopParticipant::whereIn('status', Workshops::SEATED)->distinct()->count('user_id'),
                'pending' => WorkshopParticipant::where('status', 'pending')->count(), 'alerts' => Alert::whereIn('status', ['baru', 'perlu_evaluasi'])->count(),
                'active_contracts' => Membership::where('status', 'active')->count(), 'expiring' => Membership::whereIn('status', ['active', 'trial'])->whereBetween('period_end', [now()->toDateString(), now()->addDays(30)->toDateString()])->count(),
            ],
            'upcoming' => $upcoming, 'weeks' => $weeks, 'freshness' => Analytics::freshness(),
        ];
        if (Perm::can($u, 'billing.view')) {
            $out['finance'] = ['overdue' => Invoice::where('status', 'overdue')->count(), 'open' => Invoice::whereIn('status', ['issued', 'partially_paid', 'overdue'])->count()];
        }
        return $out;
    }

    // ---------------------------------------------------------------- GIS
    public function map(Request $r)
    {
        $this->can('gis.view');
        return (new MapData($this->scope()))->schools($r->only(['region_id', 'level', 'program_id', 'layer', 'ifp_only']));
    }

    public function unmapped(Request $r)
    {
        $this->can('gis.view');
        $q = School::with('region:id,name')->where('location_status', '!=', 'verified');
        if ($r->filled('status')) {
            $q->where('location_status', $r->query('status'));
        }
        if ($r->filled('q')) {
            $q->where(fn ($x) => $x->where('name', 'like', '%'.$r->query('q').'%')->orWhere('npsn', $r->query('q')));
        }
        return $this->page($q->orderBy('name'), $r, fn ($s) => $s->toArray() + ['last_geocode' => GeocodeRequest::where('school_id', $s->id)->latest('id')->first()]);
    }

    public function geocode(Request $r, int $id)
    {
        $this->can('gis.edit');
        return app(Geo::class)->geocode(School::findOrFail($id), $this->me(), $r->input('query'));
    }

    public function setLocation(Request $r, int $id)
    {
        $this->can('gis.edit');
        $d = $r->validate(['lat' => 'required|numeric', 'lng' => 'required|numeric', 'source' => 'required|max:40', 'reason' => 'required|min:5|max:300', 'accuracy' => 'nullable|max:30']);
        return app(Geo::class)->setLocation(School::findOrFail($id), (float) $d['lat'], (float) $d['lng'], $d['source'], $d['reason'], $this->me(), $d['accuracy'] ?? null);
    }

    public function rejectLocation(Request $r, int $id)
    {
        $this->can('gis.edit');
        return app(Geo::class)->rejectLocation(School::findOrFail($id), $r->validate(['reason' => 'required|min:5|max:300'])['reason'], $this->me());
    }

    public function locationLog(Request $r)
    {
        $this->can('gis.view');
        return $this->page(SchoolLocationChange::with('actor:id,name')->join('schools', 'schools.id', '=', 'school_location_changes.school_id')->select('school_location_changes.*', 'schools.name as school_name', 'schools.npsn')->orderByDesc('school_location_changes.id'), $r);
    }

    // ---------------------------------------------------------------- Telemetri
    public function activity(Request $r)
    {
        $this->can('activity.view');
        $days = [];
        for ($i = 29; $i >= 0; $i--) {
            $d = now()->subDays($i)->toDateString();
            $days[] = ['date' => $d, 'active' => ActivityEvent::where('local_date', $d)->where('meaningful', true)->whereNotNull('user_id')->distinct()->count('user_id'),
                'events' => ActivityEvent::where('local_date', $d)->count()];
        }
        $from30 = now()->subDays(29)->toDateString();
        return [
            'days' => $days,
            'mau' => ActivityEvent::where('local_date', '>=', $from30)->where('meaningful', true)->whereNotNull('user_id')->distinct()->count('user_id'), // distinct identitas, bukan jumlah DAU
            'by_type' => ActivityEvent::where('local_date', '>=', $from30)->groupBy('type')->select('type', DB::raw('COUNT(*) n'))->pluck('n', 'type'),
            'by_source' => ActivityEvent::where('local_date', '>=', $from30)->groupBy('source')->select('source', DB::raw('COUNT(*) n'))->pluck('n', 'source'),
            'late' => ActivityEvent::where('late', true)->where('received_at', '>=', now()->subDays(30))->count(),
            'skew' => ActivityEvent::where('clock_skew', true)->where('received_at', '>=', now()->subDays(30))->count(),
            'freshness' => Analytics::freshness(),
        ];
    }

    public function events(Request $r)
    {
        $this->can('activity.view');
        $q = ActivityEvent::query()->leftJoin('users', 'users.id', '=', 'activity_events.user_id')->leftJoin('schools', 'schools.id', '=', 'activity_events.school_id')
            ->select('activity_events.*', 'users.name as user_name', 'schools.name as school_name');
        foreach (['type', 'source'] as $f) {
            if ($r->filled($f)) {
                $q->where('activity_events.'.$f, $r->query($f));
            }
        }
        if ($r->boolean('late')) {
            $q->where('late', true);
        }
        return $this->page($q->orderByDesc('activity_events.id'), $r, null, 50);
    }

    public function deadLetters(Request $r)
    {
        $this->can('activity.view');
        return $this->page(DeadLetter::where('status', $r->query('status', 'gagal'))->orderByDesc('id'), $r);
    }

    public function replay(int $id)
    {
        $this->can('integration.manage');
        return app(Telemetry::class)->replay(DeadLetter::findOrFail($id), $this->me());
    }

    public function ignoreDeadLetter(int $id)
    {
        $this->can('integration.manage');
        $d = DeadLetter::findOrFail($id);
        $d->forceFill(['status' => 'diabaikan', 'replayed_by' => $this->me()->id, 'replayed_at' => now()])->save();
        \App\Models\AuditLog::record('dead_letter_diabaikan', $d, null, null, $this->me());
        return $d;
    }

    public function syncLogs(Request $r)
    {
        $this->can('activity.view');
        return $this->page(SyncLog::query()->leftJoin('player_devices', 'player_devices.id', '=', 'sync_logs.device_id')->select('sync_logs.id', 'sync_logs.batch_id', 'sync_logs.source', 'sync_logs.count', 'sync_logs.accepted', 'sync_logs.duplicate', 'sync_logs.rejected', 'sync_logs.received_at', 'player_devices.device_code', 'player_devices.label')->orderByDesc('sync_logs.id'), $r);
    }

    public function devices(Request $r)
    {
        $this->can('activity.view');
        $q = PlayerDevice::with('school:id,name,npsn');
        if ($r->filled('kind')) {
            $q->where('kind', $r->query('kind'));
        }
        if ($r->boolean('stale')) {
            $q->where(fn ($x) => $x->whereNull('last_sync_at')->orWhere('last_sync_at', '<', now()->subHours(72)));
        }
        $from = now()->subDays(29)->toDateString();
        return $this->page($q->orderBy('last_sync_at'), $r, fn ($d) => $d->toArray() + ['sessions_30' => ActivityEvent::where('device_id', $d->id)->where('type', 'PLAYER_SESSION_COMPLETED')->where('local_date', '>=', $from)->count()]);
    }

    public function verifyDevice(Request $r, int $id)
    {
        $this->can('master.edit');
        $d = PlayerDevice::findOrFail($id);
        $v = $r->validate(['kind' => 'required|in:ifp,laptop,lainnya', 'verified_ifp' => 'required|boolean']);
        if ($v['verified_ifp'] && $v['kind'] !== 'ifp') {
            abort(422, 'Hanya perangkat berjenis IFP yang dapat diverifikasi sebagai IFP.');
        }
        $before = $d->only(['kind', 'verified_ifp']);
        $d->forceFill($v)->save();
        \App\Models\AuditLog::record('verifikasi_perangkat', $d, $before, $v, $this->me());
        // statistik IFP sekolah dihitung ulang
        foreach (ActivityEvent::where('device_id', $d->id)->whereNotNull('school_id')->select('school_id', 'local_date')->distinct()->get() as $x) {
            Telemetry::recomputeSchoolDay($x->school_id, $x->local_date->toDateString());
        }
        return $d;
    }

    public function contents(Request $r)
    {
        $this->can('content.view');
        $q = LearningContent::with('creator:id,name', 'school:id,name');
        foreach (['status', 'level', 'subject'] as $f) {
            if ($r->filled($f)) {
                $q->where($f, $r->query($f));
            }
        }
        if ($r->filled('excluded')) {
            $q->where('excluded', $r->boolean('excluded'));
        }
        if ($r->filled('q')) {
            $q->where('title', 'like', '%'.$r->query('q').'%');
        }
        $res = $this->page($q->orderByDesc('source_created_at'), $r);
        $res['summary'] = [
            'total' => LearningContent::where('excluded', false)->count(), 'validated' => LearningContent::where('excluded', false)->whereIn('status', ['validated', 'published'])->count(),
            'excluded' => LearningContent::where('excluded', true)->count(), 'versions' => DB::table('content_versions')->count(),
            'by_subject' => LearningContent::where('excluded', false)->groupBy('subject')->select('subject', DB::raw('COUNT(*) n'))->orderByDesc('n')->limit(12)->pluck('n', 'subject'),
        ];
        return $res;
    }

    public function excludeContent(Request $r, int $id)
    {
        $this->can('master.edit');
        $c = LearningContent::findOrFail($id);
        $d = $r->validate(['excluded' => 'required|boolean', 'reason' => 'required_if:excluded,true|nullable|max:200']);
        $before = $c->only(['excluded', 'excluded_reason']);
        $c->forceFill(['excluded' => $d['excluded'], 'excluded_reason' => $d['excluded'] ? $d['reason'] : null])->save();
        if ($c->creator_id) {
            Telemetry::recomputeUserDay($c->creator_id, $c->source_created_at->timezone(Telemetry::tz())->toDateString());
        }
        if ($c->school_id) {
            Telemetry::recomputeSchoolDay($c->school_id, $c->source_created_at->timezone(Telemetry::tz())->toDateString());
        }
        \App\Models\AuditLog::record('materi_kpi', $c, $before, $d, $this->me());
        return $c;
    }

    public function ifp(Request $r)
    {
        $this->can('content.view');
        $from = now()->subDays(29)->toDateString();
        $rows = SchoolDailyStatistic::where('local_date', '>=', $from)->groupBy('school_id')->select('school_id', DB::raw('SUM(ifp_sessions) ifp'), DB::raw('SUM(device_sessions) dev'))->get()->keyBy('school_id');
        $schools = School::whereIn('id', \App\Models\SchoolDevice::select('school_id')->where('is_ifp', true)->where('status', 'aktif'))->with('region:id,name')->withCount(['devices as ifp_count' => fn ($q) => $q->where('is_ifp', true)->where('status', 'aktif')])->orderBy('name')->get();
        return ['data' => $schools->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'npsn' => $s->npsn, 'kecamatan' => $s->region?->name, 'ifp_count' => $s->ifp_count,
            'ifp_sessions' => (int) ($rows[$s->id]->ifp ?? 0), 'non_ifp_sessions' => (int) (($rows[$s->id]->dev ?? 0) - ($rows[$s->id]->ifp ?? 0))]),
            'note' => 'Sesi pada laptop/perangkat lain dipisahkan dan tidak dihitung sebagai pemanfaatan IFP.'];
    }
}
