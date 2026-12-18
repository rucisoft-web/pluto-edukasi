<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Assessment;
use App\Models\AuditLog;
use App\Models\Certificate;
use App\Models\Instructor;
use App\Models\KpiDefinition;
use App\Models\KpiTarget;
use App\Models\Organization;
use App\Models\PracticeTask;
use App\Models\PracticeTaskReview;
use App\Models\Program;
use App\Models\Room;
use App\Models\RoomAllocation;
use App\Models\School;
use App\Models\TeacherProfile;
use App\Models\User;
use App\Models\Workshop;
use App\Models\WorkshopAttendance;
use App\Models\WorkshopCost;
use App\Models\WorkshopParticipant;
use App\Models\WorkshopSession;
use App\Models\WorkshopStatusLog;
use App\Models\WorkshopSurvey;
use App\Services\Analytics;
use App\Services\Attendance;
use App\Services\MasterData;
use App\Services\Scope;
use App\Services\Workshops;
use App\Support\Money;
use App\Support\Perm;
use App\Support\Xlsx;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class WorkshopController extends Controller
{
    public function __construct(private Workshops $ws, private Attendance $att) {}

    // ---------------------------------------------------------------- Program (WS-01)
    public function programs()
    {
        $this->can('workshop.view');
        return ['data' => Program::with('owner:id,name', 'sponsor:id,name', 'region:id,name')->withCount(['workshops' => fn ($q) => $q->where('status', '!=', 'batal')])->orderByDesc('year')->get()];
    }

    public function program(int $id)
    {
        $this->can('workshop.view');
        $p = Program::with('owner', 'sponsor', 'region')->findOrFail($id);
        $an = new Analytics(Scope::for($this->me()), $p);
        return ['program' => $p, 'kpis' => Perm::can($this->me(), 'kpi.view') ? $an->kpis(Perm::can($this->me(), 'finance.internal')) : [],
            'targets' => KpiTarget::where('program_id', $p->id)->orderByDesc('version')->get(), 'definitions' => KpiDefinition::orderBy('sort')->get(),
            'workshops' => Workshop::where('program_id', $p->id)->withCount(['participants as seated' => fn ($q) => $q->whereIn('status', Workshops::SEATED)])->orderBy('start_at')->get()];
    }

    public function saveProgram(Request $r, ?int $id = null)
    {
        $this->can('workshop.edit');
        $p = $id ? Program::findOrFail($id) : new Program;
        $d = $r->validate([
            'code' => ['required', 'max:40', Rule::unique('programs')->ignore($p->id)], 'name' => 'required|max:200', 'year' => 'required|integer|min:2020|max:2100',
            'organization_id' => 'required|exists:organizations,id', 'sponsor_id' => 'nullable|exists:organizations,id', 'region_id' => 'required|exists:regions,id',
            'levels' => 'required|array|min:1', 'levels.*' => Rule::in(array_keys(MasterData::LEVELS)), 'target_teachers' => 'required|integer|min:0', 'target_workshops' => 'required|integer|min:0',
            'budget' => 'required|numeric|min:0', 'period_start' => 'required|date', 'period_end' => 'required|date|after_or_equal:period_start', 'timezone' => 'required|timezone',
            'status' => 'required|in:draft,aktif,selesai,batal', 'description' => 'nullable|max:2000',
        ]);
        $d['budget'] = Money::str(Money::cents((string) $d['budget']));
        $before = $p->exists ? $p->toArray() : null;
        $p->fill($d)->save();
        AuditLog::record($before ? 'program_diubah' : 'program_dibuat', $p, $before, $d, $this->me());
        return $p;
    }

    public function saveTargets(Request $r, int $id)
    {
        $this->can('workshop.edit');
        $p = Program::findOrFail($id);
        $d = $r->validate(['targets' => 'required|array', 'targets.*' => 'nullable|numeric|min:0', 'period' => 'required|max:20']);
        foreach ($d['targets'] as $code => $val) {
            if ($val === null) {
                continue;
            }
            $def = KpiDefinition::where('code', $code)->firstOrFail();
            $v = (int) KpiTarget::where('kpi_id', $def->id)->where('program_id', $p->id)->whereNull('region_id')->where('period', $d['period'])->max('version') + 1;
            KpiTarget::create(['kpi_id' => $def->id, 'program_id' => $p->id, 'region_id' => null, 'period' => $d['period'], 'value' => $val, 'version' => $v]);
        }
        AuditLog::record('target_kpi', $p, null, $d, $this->me());
        return ['ok' => true];
    }

    // ---------------------------------------------------------------- Workshop (WS-02/03)
    public function index(Request $r)
    {
        $this->can('workshop.view');
        $q = Workshop::with('program:id,code,name', 'organizer:id,name', 'region:id,name')
            ->withCount(['participants as seated' => fn ($x) => $x->whereIn('status', Workshops::SEATED), 'participants as waitlisted' => fn ($x) => $x->where('status', 'waitlisted'), 'participants as pending' => fn ($x) => $x->where('status', 'pending')]);
        foreach (['program_id', 'status'] as $f) {
            if ($r->filled($f)) {
                $q->where($f, $r->query($f));
            }
        }
        if ($r->filled('month')) {
            $m = \Illuminate\Support\Carbon::parse($r->query('month').'-01');
            $q->where('start_at', '<', $m->copy()->endOfMonth())->where('end_at', '>', $m->copy()->startOfMonth());
        }
        return ['data' => $q->orderBy('start_at')->get()];
    }

    public function show(int $id)
    {
        $this->can('workshop.view');
        $w = Workshop::with('program', 'organizer', 'region', 'plan')->findOrFail($id);
        $jp = (int) $w->sessions()->sum('jp');
        $counts = WorkshopParticipant::where('workshop_id', $w->id)->selectRaw('status, COUNT(*) n')->groupBy('status')->pluck('n', 'status');
        return ['workshop' => $w, 'jp_scheduled' => $jp, 'counts' => $counts, 'policy' => Attendance::policy($w),
            'logs' => WorkshopStatusLog::with('actor:id,name')->where('workshop_id', $w->id)->orderByDesc('id')->get(),
            'next' => Workshops::NEXT[$w->status] ?? [], 'cancellable' => in_array($w->status, Workshops::CANCELLABLE, true),
            'registration_url' => url('/daftar/'.$w->registration_token),
            'reports' => \App\Support\Perm::can($this->me(), 'cms.view') ? \App\Services\WorkshopReport::postsFor($w) : null];
    }

    public function save(Request $r, ?int $id = null)
    {
        $this->can('workshop.edit');
        $w = $id ? Workshop::findOrFail($id) : new Workshop(['status' => 'draft', 'registration_token' => Str::lower(Str::random(24))]);
        if ($w->exists && in_array($w->status, ['selesai', 'dievaluasi', 'batal'], true)) {
            abort(422, 'Workshop yang sudah selesai/batal tidak dapat diubah.');
        }
        $d = $r->validate([
            'program_id' => 'required|exists:programs,id', 'code' => ['required', 'max:40', Rule::unique('workshops')->ignore($w->id)], 'batch_no' => 'nullable|integer|min:1',
            'name' => 'required|max:200', 'organizer_id' => ['nullable', Rule::exists('organizations', 'id')->where('type', 'event_organizer')], 'venue_name' => 'nullable|max:200', 'region_id' => 'nullable|exists:regions,id',
            'start_at' => 'required|date', 'end_at' => 'required|date|after:start_at', 'timezone' => 'required|timezone', 'capacity' => 'required|integer|min:1|max:2000',
            'jp' => 'required|integer|min:1|max:500', 'method' => 'required|in:luring,daring,campuran', 'fee' => 'nullable|numeric|min:0', 'plan_id' => 'nullable|exists:membership_plans,id',
            'mentoring_months' => 'required|integer|min:0|max:36', 'registration_closes_at' => 'nullable|date', 'notes' => 'nullable|max:2000',
        ]);
        foreach (['start_at', 'end_at', 'registration_closes_at'] as $f) {
            if (! empty($d[$f])) {
                $d[$f] = \Illuminate\Support\Carbon::parse($d[$f], $d['timezone'])->setTimezone(config('app.timezone'));
            }
        }
        if ($w->exists && $d['capacity'] < WorkshopParticipant::where('workshop_id', $w->id)->whereIn('status', Workshops::SEATED)->count()) {
            abort(422, 'Kapasitas tidak boleh lebih kecil dari jumlah peserta terkonfirmasi.');
        }
        $d['fee'] = Money::str(Money::cents((string) ($d['fee'] ?? 0)));
        $before = $w->exists ? $w->toArray() : null;
        $w->fill($d)->save();
        AuditLog::record($before ? 'workshop_diubah' : 'workshop_dibuat', $w, $before, $d, $this->me());
        return $w;
    }

    public function transition(Request $r, int $id)
    {
        $this->can('workshop.edit');
        $d = $r->validate(['to' => 'required|string', 'reason' => 'nullable|max:500']);
        return $this->ws->transition(Workshop::findOrFail($id), $d['to'], $this->me(), $d['reason'] ?? null);
    }

    public function reconcile(int $id)
    {
        $this->can('workshop.edit');
        return $this->ws->reconcile(Workshop::findOrFail($id), $this->me());
    }

    /** Aturan kelulusan per angkatan; setelah kegiatan dimulai perlu persetujuan dan audit. */
    public function savePolicy(Request $r, int $id)
    {
        $this->can('workshop.edit');
        $w = Workshop::findOrFail($id);
        $d = $r->validate(['attendance_pct' => 'required|integer|min:0|max:100', 'post_min' => 'required|numeric|min:0|max:100', 'min_tasks' => 'required|integer|min:0|max:10',
            'microteaching' => 'required|boolean', 'microteaching_min' => 'required|numeric|min:0|max:100', 'approval_ref' => 'nullable|max:100']);
        if ($w->policy_locked_at) {
            if ($this->me()->role !== 'superadmin' || empty($d['approval_ref'])) {
                abort(422, 'Kegiatan sudah dimulai. Perubahan aturan kelulusan memerlukan persetujuan (nomor persetujuan) dan hanya oleh admin PT SEN.');
            }
        }
        $before = Attendance::policy($w);
        $ref = $d['approval_ref'] ?? null;
        unset($d['approval_ref']);
        $w->forceFill(['pass_policy' => $d])->save();
        AuditLog::record('aturan_kelulusan', $w, $before, $d + ['persetujuan' => $ref], $this->me());
        return Attendance::policy($w);
    }

    // ---------------------------------------------------------------- Sesi (WS-04)
    public function sessions(int $id)
    {
        $this->can('workshop.view');
        $w = Workshop::findOrFail($id);
        return ['data' => WorkshopSession::with('instructor:id,name')->where('workshop_id', $w->id)->orderBy('starts_at')->get(), 'jp_total' => (int) $w->sessions()->sum('jp'), 'jp_target' => $w->jp];
    }

    public function saveSession(Request $r, int $id, ?int $sid = null)
    {
        $this->can('workshop.edit');
        $w = Workshop::findOrFail($id);
        $d = $r->validate(['title' => 'required|max:200', 'starts_at' => 'required|date', 'ends_at' => 'required|date', 'jp' => 'required|integer|min:1|max:20',
            'instructor_id' => 'nullable|exists:instructors,id', 'room' => 'nullable|max:60', 'material' => 'nullable|max:255', 'capacity' => 'nullable|integer|min:1']);
        $d['starts_at'] = \Illuminate\Support\Carbon::parse($d['starts_at'], $w->timezone)->setTimezone(config('app.timezone'));
        $d['ends_at'] = \Illuminate\Support\Carbon::parse($d['ends_at'], $w->timezone)->setTimezone(config('app.timezone'));
        $s = $sid ? WorkshopSession::where('workshop_id', $w->id)->findOrFail($sid) : null;
        return $this->ws->saveSession($w, $d, $s, $this->me());
    }

    public function deleteSession(int $id, int $sid)
    {
        $this->can('workshop.edit');
        $s = WorkshopSession::where('workshop_id', $id)->findOrFail($sid);
        if (WorkshopAttendance::where('session_id', $s->id)->exists()) {
            abort(422, 'Sesi yang sudah memiliki kehadiran tidak dapat dihapus.');
        }
        AuditLog::record('sesi_dihapus', $s, $s->toArray(), null, $this->me());
        $s->delete();
        return ['ok' => true];
    }

    public function sessionQr(int $id, int $sid)
    {
        $this->can('workshop.edit');
        $s = WorkshopSession::where('workshop_id', $id)->findOrFail($sid);
        $t = Attendance::token($s);
        return $t + ['url' => url('/hadir?t='.$t['token'])];
    }

    public function instructors()
    {
        $this->can('workshop.view');
        return ['data' => Instructor::orderBy('name')->get()];
    }

    public function saveInstructor(Request $r, ?int $id = null)
    {
        $this->can('workshop.edit');
        $i = $id ? Instructor::findOrFail($id) : new Instructor;
        $i->fill($r->validate(['name' => 'required|max:150', 'expertise' => 'nullable|max:200', 'phone' => 'nullable|max:40', 'status' => 'nullable|in:aktif,nonaktif']))->save();
        return $i;
    }

    // ---------------------------------------------------------------- Peserta (Bab 5)
    public function participants(Request $r, int $id)
    {
        $this->can('participant.view');
        $w = Workshop::findOrFail($id);
        $q = WorkshopParticipant::with('user:id,name,email,uuid,email_verified_at', 'school:id,name,npsn,status', 'certificate:id,participant_id,serial,revoked_at')->where('workshop_id', $w->id);
        if ($r->filled('status')) {
            $q->whereIn('status', explode(',', $r->query('status')));
        }
        if ($r->filled('q')) {
            $s = $r->query('q');
            $q->whereHas('user', fn ($x) => $x->where('name', 'like', "%$s%")->orWhere('email', 'like', "%$s%"));
        }
        return ['data' => $q->orderByRaw("CASE status WHEN 'pending' THEN 0 WHEN 'waitlisted' THEN 2 ELSE 1 END")->orderBy('waitlist_no')->orderBy('id')->get()];
    }

    /** REG-05: tambah peserta oleh admin (akun guru yang ada atau baru). */
    public function addParticipant(Request $r, int $id)
    {
        $this->can('participant.edit');
        $w = Workshop::findOrFail($id);
        $d = $r->validate(['email' => 'required|email', 'name' => 'required|max:150', 'npsn' => 'required|exists:schools,npsn', 'position' => 'nullable|max:60', 'grade_subject' => 'nullable|max:120']);
        return $this->addOne($w, $d, 'admin');
    }

    private function addOne(Workshop $w, array $d, string $source): WorkshopParticipant
    {
        $school = School::where('npsn', $d['npsn'])->firstOrFail();
        $u = User::where('email', strtolower($d['email']))->first();
        if ($u && ! $u->isTeacher()) {
            abort(422, 'Email tersebut milik akun non-guru.');
        }
        if (! $u) {
            $u = User::create(['name' => $d['name'], 'email' => $d['email'], 'kind' => 'guru', 'role' => 'guru', 'status' => 'aktif', 'email_verified_at' => now()]);
            TeacherProfile::create(['user_id' => $u->id, 'position' => $d['position'] ?? null, 'subject' => $d['grade_subject'] ?? null]);
            AuditLog::record('akun_guru_dibuat_admin', $u, null, ['email' => $u->email], $this->me());
        }
        if (! $u->currentSchoolId()) {
            app(MasterData::class)->placeTeacher($u, $school, now()->toDateString(), $this->me(), 'impor peserta');
        }
        return $this->ws->register($w, $u, $school, ['position' => $d['position'] ?? null, 'grade_subject' => $d['grade_subject'] ?? null], $source, $this->me());
    }

    public function importParticipants(Request $r, int $id)
    {
        $this->can('participant.edit');
        $w = Workshop::findOrFail($id);
        $r->validate(['file' => 'required|file|max:10240']);
        $rows = Xlsx::readAny($r->file('file')->getRealPath(), $r->file('file')->getClientOriginalName());
        $head = array_map(fn ($h) => strtolower(trim($h)), array_shift($rows) ?? []);
        $ix = array_flip($head);
        foreach (['email', 'nama', 'npsn'] as $need) {
            if (! isset($ix[$need])) {
                abort(422, "Kolom '$need' wajib ada (kolom: email, nama, npsn, jabatan, kelas_mapel).");
            }
        }
        $out = [];
        foreach ($rows as $n => $row) {
            $d = ['email' => trim($row[$ix['email']] ?? ''), 'name' => trim($row[$ix['nama']] ?? ''), 'npsn' => trim($row[$ix['npsn']] ?? ''),
                'position' => isset($ix['jabatan']) ? ($row[$ix['jabatan']] ?? null) : null, 'grade_subject' => isset($ix['kelas_mapel']) ? ($row[$ix['kelas_mapel']] ?? null) : null];
            $err = null;
            if (! filter_var($d['email'], FILTER_VALIDATE_EMAIL)) {
                $err = 'email tidak valid';
            } elseif (! School::where('npsn', $d['npsn'])->exists()) {
                $err = 'NPSN tidak ditemukan; ajukan ke antrean verifikasi sekolah';
            } elseif ($d['name'] === '') {
                $err = 'nama kosong';
            }
            if (! $err && $r->boolean('commit')) {
                try {
                    $p = $this->addOne($w, $d, 'impor');
                    $out[] = ['row' => $n + 2, 'email' => $d['email'], 'result' => Workshops::P_STATUSES[$p->status]];
                    continue;
                } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                    $err = $e->getMessage();
                }
            }
            $out[] = ['row' => $n + 2, 'email' => $d['email'], 'result' => $err ? 'gagal: '.$err : 'siap diimpor'];
        }
        if ($r->boolean('commit')) {
            AuditLog::record('impor_peserta', $w, null, ['baris' => count($out)], $this->me());
        }
        return ['rows' => $out];
    }

    public function verifyParticipant(int $id, int $pid)
    {
        $this->can('participant.edit');
        return $this->ws->verify(WorkshopParticipant::where('workshop_id', $id)->findOrFail($pid), $this->me());
    }

    public function participantStatus(Request $r, int $id, int $pid)
    {
        $this->can('participant.edit');
        $d = $r->validate(['status' => 'required|in:rejected,cancelled', 'reason' => 'required|min:5|max:300']);
        return $this->ws->setStatus(WorkshopParticipant::where('workshop_id', $id)->findOrFail($pid), $d['status'], $d['reason'], $this->me());
    }

    public function moveParticipant(Request $r, int $id, int $pid)
    {
        $this->can('participant.edit');
        $d = $r->validate(['target_id' => 'required|exists:workshops,id', 'reason' => 'required|min:5|max:300']);
        return $this->ws->move(WorkshopParticipant::where('workshop_id', $id)->findOrFail($pid), Workshop::findOrFail($d['target_id']), $d['reason'], $this->me());
    }

    public function exportParticipants(int $id)
    {
        $this->can('participant.export');
        $w = Workshop::findOrFail($id);
        $rows = [['Nama', 'Email', 'Sekolah', 'NPSN', 'Status', 'No. tunggu']];
        foreach (WorkshopParticipant::with('user', 'school')->where('workshop_id', $w->id)->get() as $p) {
            $rows[] = [$p->user->name, $p->user->email, $p->school?->name, $p->school?->npsn, Workshops::P_STATUSES[$p->status], $p->waitlist_no];
        }
        $path = storage_path('app/private/peserta-'.$w->code.'-'.Str::random(6).'.xlsx');
        @mkdir(dirname($path), 0775, true);
        Xlsx::write($path, ['Peserta' => $rows]);
        AuditLog::record('ekspor_peserta', $w, null, ['baris' => count($rows) - 1], $this->me());
        return response()->download($path, 'peserta-'.$w->code.'.xlsx')->deleteFileAfterSend();
    }

    // ---------------------------------------------------------------- Kehadiran (ATT-01/02)
    public function attendance(int $id)
    {
        $this->can('participant.view');
        $w = Workshop::findOrFail($id);
        $sessions = WorkshopSession::where('workshop_id', $w->id)->orderBy('starts_at')->get(['id', 'title', 'starts_at', 'jp']);
        $ps = WorkshopParticipant::with('user:id,name', 'school:id,name')->where('workshop_id', $w->id)->whereIn('status', Workshops::SEATED)->orderBy('id')->get();
        $att = WorkshopAttendance::whereIn('participant_id', $ps->pluck('id'))->get()->groupBy('participant_id');
        $total = (int) $sessions->sum('jp');
        $rows = $ps->map(function ($p) use ($att, $sessions, $total) {
            $mine = ($att[$p->id] ?? collect())->keyBy('session_id');
            $jp = $sessions->filter(fn ($s) => ($mine[$s->id]->status ?? null) === 'hadir')->sum('jp');
            return ['id' => $p->id, 'name' => $p->user->name, 'school' => $p->school?->name, 'cells' => $mine->map->only(['status', 'method', 'checked_at', 'reason']), 'jp' => $jp, 'pct' => $total ? round($jp / $total * 100, 1) : 0];
        });
        return ['sessions' => $sessions, 'rows' => $rows, 'jp_total' => $total];
    }

    public function correctAttendance(Request $r, int $id)
    {
        $this->can('participant.edit');
        $d = $r->validate(['participant_id' => 'required|integer', 'session_id' => 'required|integer', 'status' => 'required|in:hadir,izin,sakit,tidak_hadir', 'reason' => 'required|min:5|max:300']);
        $p = WorkshopParticipant::where('workshop_id', $id)->findOrFail($d['participant_id']);
        $s = WorkshopSession::where('workshop_id', $id)->findOrFail($d['session_id']);
        return $this->att->correct($p, $s, $d['status'], $d['reason'], $this->me());
    }

    // ---------------------------------------------------------------- Asesmen, tugas, survei, sertifikat
    public function results(int $id)
    {
        $this->can('participant.view');
        $w = Workshop::findOrFail($id);
        $ps = WorkshopParticipant::with('user:id,name', 'school:id,name', 'certificate')->where('workshop_id', $w->id)->whereIn('status', Workshops::SEATED)->orderBy('id')->get();
        $as = Assessment::whereIn('participant_id', $ps->pluck('id'))->orderBy('attempt')->get()->groupBy('participant_id');
        $ts = PracticeTask::whereIn('participant_id', $ps->pluck('id'))->with('reviews')->get()->groupBy('participant_id');
        return ['policy' => Attendance::policy($w), 'rows' => $ps->map(fn ($p) => [
            'id' => $p->id, 'name' => $p->user->name, 'school' => $p->school?->name, 'status' => $p->status, 'assessments' => $as[$p->id] ?? [], 'tasks' => $ts[$p->id] ?? [],
            'certificate' => $p->certificate, 'eval' => $this->att->evaluate($p),
        ])];
    }

    public function saveAssessment(Request $r, int $id)
    {
        $this->can('participant.edit');
        $d = $r->validate(['participant_id' => 'required|integer', 'type' => 'required|in:pre,post,microteaching', 'score' => 'required|numeric|min:0|max:100', 'form_version' => 'required|max:20', 'taken_at' => 'nullable|date']);
        $p = WorkshopParticipant::where('workshop_id', $id)->whereIn('status', Workshops::SEATED)->findOrFail($d['participant_id']);
        $attempt = (int) Assessment::where('participant_id', $p->id)->where('type', $d['type'])->max('attempt') + 1;
        $pol = Attendance::policy($p->workshop);
        $min = $d['type'] === 'post' ? $pol['post_min'] : ($d['type'] === 'microteaching' ? $pol['microteaching_min'] : null);
        $a = Assessment::create(['participant_id' => $p->id, 'type' => $d['type'], 'form_version' => $d['form_version'], 'attempt' => $attempt, 'score' => $d['score'],
            'passed' => $min === null ? null : $d['score'] >= $min, 'taken_at' => $d['taken_at'] ?? now(), 'recorded_by' => $this->me()->id]);
        AuditLog::record('nilai_asesmen', $a, null, $a->only(['type', 'attempt', 'score', 'form_version']), $this->me());
        return $a;
    }

    public function saveTask(Request $r, int $id)
    {
        $this->can('participant.edit');
        $d = $r->validate(['participant_id' => 'required|integer', 'title' => 'required|max:200', 'content_uuid' => 'required|max:64']);
        $p = WorkshopParticipant::where('workshop_id', $id)->findOrFail($d['participant_id']);
        if (PracticeTask::where('participant_id', $p->id)->where('content_uuid', $d['content_uuid'])->exists()) {
            abort(409, 'Materi (Content ID) ini sudah dikumpulkan sebagai tugas.');
        }
        return PracticeTask::create($d + ['status' => 'dikumpulkan']);
    }

    /** ATT-04: penilaian berrubrik; revisi tercatat. */
    public function reviewTask(Request $r, int $id, int $tid)
    {
        $this->can('participant.edit');
        $t = PracticeTask::whereHas('participant', fn ($q) => $q->where('workshop_id', $id))->findOrFail($tid);
        $d = $r->validate(['status' => 'required|in:revisi,lulus,tidak_lulus', 'notes' => 'nullable|max:2000', 'rubric' => 'required|array', 'rubric.*' => 'integer|min:1|max:4']);
        $score = round(array_sum($d['rubric']) / (count($d['rubric']) * 4) * 100, 1);
        $rev = $t->revision + 1;
        PracticeTaskReview::create(['task_id' => $t->id, 'revision' => $rev, 'score' => $score, 'status' => $d['status'], 'notes' => $d['notes'] ?? null, 'rubric_scores' => $d['rubric'], 'reviewer_id' => $this->me()->id, 'created_at' => now()]);
        $t->forceFill(['status' => $d['status'], 'score' => $score, 'notes' => $d['notes'] ?? null, 'rubric_scores' => $d['rubric'], 'reviewer_id' => $this->me()->id, 'reviewed_at' => now(), 'revision' => $rev])->save();
        AuditLog::record('nilai_tugas', $t, null, ['revisi' => $rev, 'skor' => $score, 'status' => $d['status']], $this->me());
        return $t->load('reviews');
    }

    public function surveys(int $id)
    {
        $this->can('workshop.view');
        $ids = WorkshopParticipant::where('workshop_id', $id)->pluck('id');
        $s = WorkshopSurvey::whereIn('participant_id', $ids);
        return ['count' => (clone $s)->count(), 'respondents_of' => WorkshopParticipant::where('workshop_id', $id)->whereIn('status', Workshops::SEATED)->count(),
            'avg' => ['overall' => round((float) (clone $s)->avg('overall'), 2), 'material' => round((float) (clone $s)->avg('material'), 2), 'instructor' => round((float) (clone $s)->avg('instructor'), 2), 'venue' => round((float) (clone $s)->avg('venue'), 2)],
            'obstacles' => (clone $s)->whereNotNull('obstacles')->latest()->limit(50)->pluck('obstacles')];
    }

    public function issueCertificates(Request $r, int $id)
    {
        $this->can('participant.edit');
        $ids = $r->validate(['participant_ids' => 'required|array'])['participant_ids'];
        $out = [];
        foreach (WorkshopParticipant::where('workshop_id', $id)->whereIn('id', $ids)->get() as $p) {
            try {
                $c = $this->att->issue($p, $this->me());
                $out[] = ['id' => $p->id, 'ok' => true, 'serial' => $c->serial];
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                $out[] = ['id' => $p->id, 'ok' => false, 'message' => $e->getMessage()];
            }
        }
        return ['results' => $out];
    }

    public function revokeCertificate(Request $r, int $cid)
    {
        $this->can('participant.edit');
        return $this->att->revoke(Certificate::findOrFail($cid), $r->validate(['reason' => 'required|min:5|max:300'])['reason'], $this->me());
    }

    // ---------------------------------------------------------------- Rooming list (WS-06/07)
    public function rooming(int $id)
    {
        $w = Workshop::with('organizer')->findOrFail($id);
        $this->authorizeRooming($w);
        $rooms = Room::with(['allocations.participant.user:id,name'])->where('workshop_id', $w->id)->orderByRaw('LENGTH(number), number')->get();
        $unalloc = WorkshopParticipant::with('user:id,name', 'school:id,name')->where('workshop_id', $w->id)->whereIn('status', Workshops::SEATED)->whereDoesntHave('allocation')->get();
        $eo = $this->me()->isEo();
        return ['workshop' => $w->only(['id', 'code', 'name', 'start_at', 'end_at', 'timezone']) + ['venue' => $w->venue_name, 'organizer' => $w->organizer?->name], 'summary' => $this->ws->roomingSummary($w),
            'rooms' => $rooms->map(fn ($rm) => ['id' => $rm->id, 'number' => $rm->number, 'type' => $rm->type, 'capacity' => $rm->capacity,
                'allocations' => $rm->allocations->map(fn ($a) => ['id' => $a->id, 'name' => $a->participant->user->name, 'participant_id' => $eo ? null : $a->participant_id, 'stay_from' => $a->stay_from->toDateString(), 'stay_to' => $a->stay_to->toDateString(), 'special_needs' => $a->special_needs, 'diet' => $a->diet])]),
            'unallocated' => $eo ? [] : $unalloc->map(fn ($p) => ['id' => $p->id, 'name' => $p->user->name, 'school' => $p->school?->name])];
    }

    private function authorizeRooming(Workshop $w): void
    {
        $u = $this->me();
        if ($u->isEo()) {
            if (! $w->organizer_id || $w->organizer_id !== $u->organization_id) {
                abort(403, 'Workshop ini tidak ditangani Event Organizer Anda.');
            }
            return;
        }
        $this->can('workshop.view');
    }

    public function addRooms(Request $r, int $id)
    {
        $this->can('workshop.edit');
        $w = Workshop::findOrFail($id);
        $d = $r->validate(['prefix' => 'nullable|max:5', 'start' => 'required|integer|min:1', 'count' => 'required|integer|min:1|max:200', 'type' => 'required|in:single,twin,triple', 'capacity' => 'required|integer|min:1|max:4']);
        $made = 0;
        for ($i = 0; $i < $d['count']; $i++) {
            $no = ($d['prefix'] ?? '').($d['start'] + $i);
            if (! Room::where('workshop_id', $w->id)->where('number', $no)->exists()) {
                Room::create(['workshop_id' => $w->id, 'number' => $no, 'type' => $d['type'], 'capacity' => $d['capacity']]);
                $made++;
            }
        }
        AuditLog::record('kamar_ditambah', $w, null, ['jumlah' => $made], $this->me());
        return ['created' => $made];
    }

    public function allocate(Request $r, int $id)
    {
        $this->can('workshop.edit');
        $d = $r->validate(['room_id' => 'required|integer', 'participant_id' => 'required|integer', 'stay_from' => 'required|date', 'stay_to' => 'required|date', 'special_needs' => 'nullable|max:120', 'diet' => 'nullable|max:60']);
        $room = Room::where('workshop_id', $id)->findOrFail($d['room_id']);
        $p = WorkshopParticipant::where('workshop_id', $id)->findOrFail($d['participant_id']);
        return $this->ws->allocate($room, $p, $d['stay_from'], $d['stay_to'], $d['special_needs'] ?? null, $d['diet'] ?? null, $this->me());
    }

    public function autoAllocate(int $id)
    {
        $this->can('workshop.edit');
        return $this->ws->autoAllocate(Workshop::findOrFail($id), $this->me());
    }

    public function deallocate(int $id, int $aid)
    {
        $this->can('workshop.edit');
        $a = RoomAllocation::whereIn('room_id', Room::select('id')->where('workshop_id', $id))->findOrFail($aid);
        AuditLog::record('alokasi_dihapus', $a, $a->toArray(), null, $this->me());
        $a->delete();
        return ['ok' => true];
    }

    /** WS-07: ekspor untuk Event Organizer hanya nama, kamar, tanggal, kebutuhan layanan relevan. Tanpa aktivitas, NIP, billing. */
    public function exportRooming(int $id)
    {
        $w = Workshop::findOrFail($id);
        $this->authorizeRooming($w);
        $rows = [['Kamar', 'Tipe', 'Nama tamu', 'Check-in', 'Check-out', 'Kebutuhan khusus', 'Diet']];
        foreach (Room::with('allocations.participant.user')->where('workshop_id', $w->id)->orderByRaw('LENGTH(number), number')->get() as $rm) {
            foreach ($rm->allocations as $a) {
                $rows[] = [$rm->number, $rm->type, $a->participant->user->name, $a->stay_from->format('d-m-Y'), $a->stay_to->format('d-m-Y'), $a->special_needs, $a->diet];
            }
        }
        $sum = $this->ws->roomingSummary($w);
        $cons = [['Tanggal (malam)', 'Jumlah tamu']];
        foreach ($sum['per_night'] as $d => $n) {
            $cons[] = [$d, $n];
        }
        $path = storage_path('app/private/rooming-'.$w->code.'-'.Str::random(6).'.xlsx');
        @mkdir(dirname($path), 0775, true);
        Xlsx::write($path, ['Rooming list' => $rows, 'Kamar-malam & konsumsi' => array_merge($cons, [[], ['Total kamar-malam', $sum['room_nights']], ['Total orang-malam', $sum['person_nights']]])]);
        AuditLog::record('ekspor_rooming', $w, null, ['baris' => count($rows) - 1], $this->me());
        return response()->download($path, 'rooming-'.$w->code.'.xlsx')->deleteFileAfterSend();
    }

    // ---------------------------------------------------------------- Realisasi biaya (WS-08)
    public function costs(int $id)
    {
        $this->can('workshop.view');
        $w = Workshop::findOrFail($id);
        $internal = Perm::can($this->me(), 'finance.internal');
        $rows = WorkshopCost::where('workshop_id', $w->id)->when(! $internal, fn ($q) => $q->where('funding', 'program'))->orderBy('id')->get();
        $sum = fn ($f, $col) => Money::str($rows->where('funding', $f)->sum(fn ($x) => Money::cents($x->{$col} ?? 0)));
        return ['data' => $rows, 'internal_visible' => $internal, 'totals' => [
            'program' => ['planned' => $sum('program', 'planned_amount'), 'actual' => $sum('program', 'actual_amount')],
            'internal' => $internal ? ['planned' => $sum('internal', 'planned_amount'), 'actual' => $sum('internal', 'actual_amount')] : null]];
    }

    public function saveCost(Request $r, int $id, ?int $cid = null)
    {
        $this->can('workshop.edit');
        $w = Workshop::findOrFail($id);
        $c = $cid ? WorkshopCost::where('workshop_id', $w->id)->findOrFail($cid) : new WorkshopCost(['workshop_id' => $w->id, 'status' => 'draft']);
        if ($c->exists && $c->status === 'disetujui') {
            abort(422, 'Komponen yang sudah disetujui tidak dapat diubah; ajukan perubahan sebagai komponen koreksi.');
        }
        $d = $r->validate(['component' => 'required|max:60', 'funding' => 'required|in:program,internal', 'planned_amount' => 'required|numeric|min:0', 'actual_amount' => 'nullable|numeric|min:0', 'notes' => 'nullable|max:1000', 'document' => 'nullable|file|max:10240|mimes:pdf,jpg,jpeg,png']);
        if ($d['funding'] === 'internal') {
            $this->can('finance.internal');
        }
        if ($r->hasFile('document')) {
            $c->document_path = $r->file('document')->store('private/costs/'.$w->id, 'local');
            $c->document_name = $r->file('document')->getClientOriginalName();
        }
        unset($d['document']);
        $d['planned_amount'] = Money::str(Money::cents((string) $d['planned_amount']));
        $d['actual_amount'] = isset($d['actual_amount']) && $d['actual_amount'] !== null ? Money::str(Money::cents((string) $d['actual_amount'])) : null;
        $before = $c->exists ? $c->toArray() : null;
        $c->fill($d)->save();
        AuditLog::record($before ? 'biaya_diubah' : 'biaya_dibuat', $c, $before, $d, $this->me());
        return $c;
    }

    public function costStatus(Request $r, int $id, int $cid)
    {
        $c = WorkshopCost::where('workshop_id', $id)->findOrFail($cid);
        $to = $r->validate(['to' => 'required|in:diajukan,disetujui,ditolak', 'notes' => 'nullable|max:500'])['to'];
        if ($to === 'diajukan') {
            $this->can('workshop.edit');
            if ($c->status !== 'draft' && $c->status !== 'ditolak') {
                abort(422, 'Hanya draft/ditolak yang dapat diajukan.');
            }
        } else {
            $this->can('cost.approve');
            if ($c->status !== 'diajukan') {
                abort(422, 'Hanya komponen yang diajukan yang dapat disetujui/ditolak.');
            }
        }
        $before = ['status' => $c->status];
        $c->forceFill(['status' => $to] + ($to === 'disetujui' ? ['approved_by' => $this->me()->id, 'approved_at' => now()] : []))->save();
        AuditLog::record('biaya_status', $c, $before, ['status' => $to, 'catatan' => $r->input('notes')], $this->me());
        return $c;
    }

    public function costDocument(int $id, int $cid)
    {
        $this->can('workshop.view');
        $c = WorkshopCost::where('workshop_id', $id)->findOrFail($cid);
        if ($c->funding === 'internal') {
            $this->can('finance.internal');
        }
        abort_unless($c->document_path && Storage::disk('local')->exists($c->document_path), 404);
        return Storage::disk('local')->download($c->document_path, $c->document_name);
    }

    public function organizers()
    {
        $this->can('workshop.view');
        return ['data' => Organization::where('type', 'event_organizer')->orderBy('name')->get(['id', 'name', 'address'])];
    }
}
