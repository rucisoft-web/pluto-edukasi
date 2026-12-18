<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityEvent;
use App\Models\AuditLog;
use App\Models\IdentityConflict;
use App\Models\LearningContent;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\PlayerDevice;
use App\Models\Region;
use App\Models\School;
use App\Models\SchoolDevice;
use App\Models\SchoolLocationChange;
use App\Models\SchoolRequest;
use App\Models\TeacherProfile;
use App\Models\TeacherSchoolHistory;
use App\Models\User;
use App\Models\WorkshopParticipant;
use App\Services\Analytics;
use App\Services\MasterData;
use App\Services\Memberships;
use App\Services\Workshops;
use App\Support\Xlsx;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MasterController extends Controller
{
    public function __construct(private MasterData $md) {}

    // ---------------------------------------------------------------- Wilayah
    public function regions(Request $r)
    {
        $this->can('master.view');
        $q = Region::query()->withCount('children')->orderBy('code');
        if ($r->filled('parent_id')) {
            $q->where('parent_id', $r->integer('parent_id'));
        } elseif (! $r->filled('type') && ! $r->filled('q')) {
            $q->whereNull('parent_id');
        }
        if ($r->filled('type')) {
            $q->where('type', $r->query('type'));
        }
        if ($r->filled('q')) {
            $q->where('name', 'like', '%'.$r->query('q').'%');
        }
        return ['data' => $q->limit(500)->get()];
    }

    public function importRegions(Request $r)
    {
        $this->can('master.edit');
        $r->validate(['file' => 'required|file|max:10240', 'source_version' => 'required|max:60']);
        $rows = Xlsx::readAny($r->file('file')->getRealPath(), $r->file('file')->getClientOriginalName());
        return $this->md->importRegions($rows, $r->input('source_version'), $r->boolean('commit'), $this->me());
    }

    // ---------------------------------------------------------------- Sekolah
    public function schools(Request $r)
    {
        $this->can('master.view');
        $q = School::query()->with('region:id,name,code,parent_id')->withCount(['devices as ifp_count' => fn ($x) => $x->where('is_ifp', true)->where('status', 'aktif')]);
        if ($r->filled('q')) {
            $s = trim($r->query('q'));
            $q->where(fn ($x) => $x->where('npsn', $s)->orWhere('name', 'like', "%$s%"));
        }
        if ($r->filled('region_id')) {
            $q->whereIn('region_id', Region::descendantIds([$r->integer('region_id')]));
        }
        foreach (['level', 'location_status', 'status', 'ownership'] as $f) {
            if ($r->filled($f)) {
                $q->where($f, $r->query($f));
            }
        }
        return $this->page($q->orderBy('name'), $r);
    }

    public function school(int $id)
    {
        $this->can('master.view');
        $s = School::with('region', 'devices.player')->findOrFail($id);
        $chain = array_map(fn ($x) => ['id' => $x->id, 'name' => $x->name, 'type' => $x->type, 'code' => $x->code], $s->region->chain());
        $parts = WorkshopParticipant::with('user:id,name,uuid', 'workshop:id,code,name,status')->where('school_id', $s->id)->latest('id')->get()
            ->map(fn ($p) => ['id' => $p->id, 'user' => $p->user, 'workshop' => $p->workshop, 'status' => $p->status]);
        $teachers = TeacherSchoolHistory::with('user:id,name,uuid,email')->where('school_id', $s->id)->orderByDesc('valid_from')->get();
        $mems = Membership::with('plan')->where('school_id', $s->id)->orWhereIn('id', \App\Models\MembershipSeat::select('membership_id')->whereIn('user_id', $teachers->pluck('user_id')))->get()
            ->map(fn ($m) => ['id' => $m->id, 'number' => $m->number, 'plan' => $m->plan->name, 'status' => $m->status, 'period_end' => $m->period_end->toDateString(), 'expiring_soon' => $m->expiring_soon, 'institutional' => $m->school_id === $s->id]);
        $from = now()->subDays(29)->toDateString();
        $activity = [
            'active_30' => ActivityEvent::where('school_id', $s->id)->where('meaningful', true)->where('local_date', '>=', $from)->whereNotNull('user_id')->distinct()->count('user_id'),
            'contents' => LearningContent::where('school_id', $s->id)->where('excluded', false)->count(),
            'ifp_sessions_30' => ActivityEvent::where('school_id', $s->id)->where('type', 'PLAYER_SESSION_COMPLETED')->where('local_date', '>=', $from)->whereIn('device_id', PlayerDevice::select('id')->where('verified_ifp', true))->count(),
            'last_sync' => PlayerDevice::where('school_id', $s->id)->max('last_sync_at'),
            'classes' => array_count_values(array_column(Analytics::classify($teachers->whereNull('valid_to')->pluck('user_id')->all()), 'class')),
        ];
        return ['school' => $s, 'chain' => $chain, 'participants' => $parts, 'teachers' => $teachers, 'memberships' => $mems, 'activity' => $activity,
            'location_history' => SchoolLocationChange::with('actor:id,name')->where('school_id', $s->id)->orderByDesc('id')->get(),
            'audit' => AuditLog::with('actor:id,name')->where('entity_type', 'School')->where('entity_id', (string) $s->id)->orderByDesc('id')->limit(50)->get()];
    }

    public function saveSchool(Request $r, ?int $id = null)
    {
        $this->can('master.edit');
        $s = $id ? School::findOrFail($id) : new School;
        $d = $r->validate([
            'npsn' => ['required', 'regex:/^[0-9A-Z]{8}$/', Rule::unique('schools', 'npsn')->ignore($s->id)],
            'name' => 'required|max:200', 'level' => ['required', Rule::in(array_keys(MasterData::LEVELS))], 'ownership' => 'required|in:negeri,swasta',
            'region_id' => ['required', Rule::exists('regions', 'id')->where('type', 'kecamatan')], 'address' => 'nullable|max:255', 'village' => 'nullable|max:100',
            'phone' => 'nullable|max:40', 'email' => 'nullable|email', 'principal_name' => 'nullable|max:150',
            'teacher_count' => 'nullable|integer|min:0', 'student_count' => 'nullable|integer|min:0', 'counts_as_of' => 'nullable|date', 'source' => 'nullable|max:60',
        ]);
        if ($s->exists && $s->status === 'terverifikasi' && ! $r->boolean('confirm_overwrite') && $s->npsn !== $d['npsn']) {
            abort(422, 'NPSN sekolah terverifikasi tidak dapat diubah tanpa konfirmasi.');
        }
        $before = $s->exists ? $s->only(array_keys($d)) : null;
        $s->fill($d);
        if (! $s->exists) {
            $s->status = 'terverifikasi';
            $s->verified_at = now();
        }
        $s->save();
        AuditLog::record($before ? 'sekolah_diubah' : 'sekolah_dibuat', $s, $before, $d, $this->me());
        return $s;
    }

    public function importSchools(Request $r)
    {
        $this->can('master.edit');
        $r->validate(['file' => 'required|file|max:20480']);
        $rows = Xlsx::readAny($r->file('file')->getRealPath(), $r->file('file')->getClientOriginalName());
        $res = $this->md->importSchools($rows, $r->boolean('commit'), $r->boolean('overwrite'), $this->me());
        if ($r->boolean('commit')) {
            AuditLog::record('impor_sekolah', ['School', null], null, $res['summary'] ?? [], $this->me());
        }
        return $res;
    }

    public function schoolTemplate()
    {
        $this->can('master.view');
        $path = storage_path('app/template-impor-sekolah.xlsx');
        Xlsx::write($path, ['Sekolah' => [MasterData::SCHOOL_COLUMNS, ['20212345', 'SD Negeri Contoh 1', 'sd', 'negeri', '32.04.01', 'Jl. Contoh No. 1', 'Contoh', '022-000000', '', 'Nama Kepala', '12', '240', now()->toDateString(), 'Dapodik']]]);
        return response()->download($path, 'template-impor-sekolah.xlsx');
    }

    // Antrean verifikasi sekolah (MD-03)
    public function schoolRequests(Request $r)
    {
        $this->can('participant.view');
        return ['data' => SchoolRequest::with('region', 'requester:id,name,email')->where('status', $r->query('status', 'menunggu'))->latest()->get()];
    }

    public function handleSchoolRequest(Request $r, int $id)
    {
        $this->can('participant.edit');
        $req = SchoolRequest::findOrFail($id);
        if ($req->status !== 'menunggu') {
            abort(422, 'Permintaan sudah diproses.');
        }
        $d = $r->validate(['action' => 'required|in:link,create,reject', 'school_id' => 'required_if:action,link|nullable|exists:schools,id', 'npsn' => 'required_if:action,create|nullable|regex:/^[0-9A-Z]{8}$/', 'notes' => 'nullable|max:500', 'source' => 'required_if:action,create|nullable|max:60']);
        $school = null;
        if ($d['action'] === 'link') {
            $school = School::findOrFail($d['school_id']);
        } elseif ($d['action'] === 'create') {
            if (School::where('npsn', $d['npsn'])->exists()) {
                abort(409, 'NPSN sudah ada. Gunakan "tautkan ke sekolah yang ada".');
            }
            $school = School::create(['npsn' => $d['npsn'], 'name' => $req->name, 'level' => $req->level ?? 'sd', 'ownership' => 'negeri', 'region_id' => $req->region_id, 'address' => $req->address,
                'source' => $d['source'], 'status' => 'terverifikasi', 'verified_at' => now()]);
            AuditLog::record('sekolah_dibuat_verifikasi', $school, null, ['npsn' => $school->npsn, 'sumber' => $d['source']], $this->me());
        }
        $req->forceFill(['status' => $d['action'] === 'reject' ? 'ditolak' : 'disetujui', 'school_id' => $school?->id, 'handled_by' => $this->me()->id, 'handled_at' => now(), 'notes' => $d['notes'] ?? null])->save();
        if ($school && $req->requested_by) {
            WorkshopParticipant::where('user_id', $req->requested_by)->whereNull('school_id')->where('status', 'pending')->update(['school_id' => $school->id]);
            if (! TeacherSchoolHistory::where('user_id', $req->requested_by)->exists()) {
                $this->md->placeTeacher(User::find($req->requested_by), $school, now()->toDateString(), $this->me(), 'verifikasi sekolah registrasi');
            }
        }
        AuditLog::record('verifikasi_sekolah', $req, null, ['aksi' => $d['action'], 'school_id' => $school?->id], $this->me());
        return $req;
    }

    // ---------------------------------------------------------------- Perangkat IFP (MD-05)
    public function saveDevice(Request $r, int $schoolId, ?int $id = null)
    {
        $this->can('master.edit');
        $school = School::findOrFail($schoolId);
        $dev = $id ? SchoolDevice::where('school_id', $school->id)->findOrFail($id) : new SchoolDevice(['school_id' => $school->id]);
        $d = $r->validate([
            'asset_no' => ['required', 'max:60', Rule::unique('school_devices')->where('school_id', $school->id)->ignore($dev->id)],
            'brand' => 'nullable|max:60', 'os' => 'nullable|max:60', 'year_received' => 'nullable|integer|min:2000|max:2100', 'source' => 'nullable|max:60',
            'is_ifp' => 'boolean', 'status' => 'required|in:aktif,rusak,hilang,dihapus', 'connectivity' => 'nullable|in:baik,terbatas,tidak_ada', 'player_device_code' => 'nullable|max:64',
        ]);
        $player = null;
        if (! empty($d['player_device_code'])) {
            $player = PlayerDevice::firstOrCreate(['device_code' => $d['player_device_code']], ['school_id' => $school->id, 'kind' => ($d['is_ifp'] ?? true) ? 'ifp' : 'lainnya', 'label' => $d['asset_no']]);
            if ($player->school_id && $player->school_id !== $school->id) {
                abort(422, 'Device ID Player sudah terdaftar di sekolah lain.');
            }
            $player->forceFill(['school_id' => $school->id, 'kind' => ($d['is_ifp'] ?? true) ? 'ifp' : 'laptop', 'verified_ifp' => (bool) ($d['is_ifp'] ?? true)])->save();
        }
        unset($d['player_device_code']);
        $before = $dev->exists ? $dev->toArray() : null;
        $dev->fill($d + ['player_device_id' => $player?->id ?? $dev->player_device_id])->save();
        AuditLog::record($before ? 'perangkat_diubah' : 'perangkat_dibuat', $dev, $before, $dev->toArray(), $this->me());
        return $dev->load('player');
    }

    /** Kredensial perangkat Player (pmd_…), tampil sekali. */
    public function deviceCredential(int $schoolId, int $id)
    {
        $this->can('master.edit');
        $dev = SchoolDevice::where('school_id', $schoolId)->findOrFail($id);
        if (! $dev->player) {
            abort(422, 'Isi Device ID Player terlebih dahulu.');
        }
        $raw = 'pmd_'.\Illuminate\Support\Str::random(40);
        $dev->player->forceFill(['credential_hash' => hash('sha256', $raw)])->save();
        AuditLog::record('kredensial_perangkat', $dev->player, null, ['device' => $dev->player->device_code], $this->me());
        return ['credential' => $raw, 'device_code' => $dev->player->device_code];
    }

    // ---------------------------------------------------------------- Organisasi (MD-06)
    public function organizations(Request $r)
    {
        $this->can('master.view');
        $q = Organization::with('region:id,name')->orderBy('type')->orderBy('name');
        if ($r->filled('type')) {
            $q->whereIn('type', explode(',', $r->query('type')));
        }
        return ['data' => $q->get()];
    }

    public function saveOrganization(Request $r, ?int $id = null)
    {
        $this->can('master.edit');
        $o = $id ? Organization::findOrFail($id) : new Organization;
        $d = $r->validate(['type' => 'required|in:pt_sen,dinas_provinsi,cabang_dinas,dinas_kabkota,pemda,kkg,mgmp,event_organizer,sponsor,sekolah,lainnya', 'name' => 'required|max:200', 'region_id' => 'nullable|exists:regions,id',
            'address' => 'nullable|max:255', 'contact_name' => 'nullable|max:150', 'contact_email' => 'nullable|email', 'contact_phone' => 'nullable|max:40', 'status' => 'required|in:aktif,nonaktif']);
        $before = $o->exists ? $o->toArray() : null;
        $o->fill($d)->save();
        AuditLog::record($before ? 'organisasi_diubah' : 'organisasi_dibuat', $o, $before, $d, $this->me());
        return $o;
    }

    // ---------------------------------------------------------------- Guru
    public function teachers(Request $r)
    {
        $this->can('participant.view');
        $q = User::query()->where('kind', 'guru')->with('profile');
        if ($r->filled('q')) {
            $s = $r->query('q');
            $q->where(fn ($x) => $x->where('name', 'like', "%$s%")->orWhere('email', 'like', "%$s%"));
        }
        if ($r->filled('school_id')) {
            $q->whereIn('id', TeacherSchoolHistory::select('user_id')->where('school_id', $r->integer('school_id'))->whereNull('valid_to'));
        }
        $res = $this->page($q->orderBy('name'), $r, null);
        $ids = collect($res['data'])->pluck('id')->all();
        $cls = Analytics::classify($ids);
        $res['data'] = collect($res['data'])->map(fn ($u) => ['id' => $u->id, 'uuid' => $u->uuid, 'name' => $u->name, 'email' => $u->email, 'status' => $u->status,
            'school' => $u->schoolAt()?->only(['id', 'name', 'npsn']), 'subject' => $u->profile?->subject, 'activity' => $cls[$u->id] ?? null,
            'workshops' => WorkshopParticipant::where('user_id', $u->id)->count()])->values();
        return $res;
    }

    public function teacher(int $id)
    {
        $this->can('participant.view');
        $u = User::where('kind', 'guru')->with('profile')->findOrFail($id);
        $ms = app(Memberships::class);
        return [
            'user' => $u->only(['id', 'uuid', 'name', 'email', 'phone', 'status', 'email_verified_at', 'last_login_at', 'created_at']),
            'profile' => $u->profile ? ['position' => $u->profile->position, 'grade' => $u->profile->grade, 'subject' => $u->profile->subject, 'has_nip' => (bool) $u->profile->nip] : null,
            'histories' => TeacherSchoolHistory::with('school:id,name,npsn')->where('user_id', $u->id)->orderByDesc('valid_from')->get(),
            'participations' => WorkshopParticipant::with('workshop:id,code,name,status,start_at', 'school:id,name', 'certificate')->where('user_id', $u->id)->get(),
            'seats' => \App\Models\MembershipSeat::with('membership.plan')->where('user_id', $u->id)->orderByDesc('valid_from')->get(),
            'entitlements' => $ms->entitlements($u),
            'activity' => Analytics::classify([$u->id])[$u->id] ?? null,
            'contents' => LearningContent::where('creator_id', $u->id)->orderByDesc('source_created_at')->limit(50)->get(),
            'conflicts' => IdentityConflict::where('user_id', $u->id)->orWhere('candidate_user_id', $u->id)->get(),
        ];
    }

    public function placeTeacher(Request $r, int $id)
    {
        $this->can('participant.edit');
        $d = $r->validate(['school_id' => 'required|exists:schools,id', 'valid_from' => 'required|date', 'reason' => 'required|min:5|max:200']);
        $u = User::where('kind', 'guru')->findOrFail($id);
        return $this->md->placeTeacher($u, School::findOrFail($d['school_id']), $d['valid_from'], $this->me(), $d['reason']);
    }

    public function updateTeacher(Request $r, int $id)
    {
        $this->can('participant.edit');
        $u = User::where('kind', 'guru')->findOrFail($id);
        $d = $r->validate(['name' => 'required|max:150', 'phone' => 'nullable|max:40', 'position' => 'nullable|max:60', 'grade' => 'nullable|max:60', 'subject' => 'nullable|max:100', 'reason' => 'required|min:5|max:200', 'status' => 'required|in:aktif,nonaktif']);
        $before = $u->only(['name', 'phone', 'status']) + ($u->profile?->only(['position', 'grade', 'subject']) ?? []);
        $u->forceFill(['name' => $d['name'], 'phone' => $d['phone'], 'status' => $d['status']])->save();
        TeacherProfile::updateOrCreate(['user_id' => $u->id], ['position' => $d['position'], 'grade' => $d['grade'], 'subject' => $d['subject']]);
        AuditLog::record('koreksi_data_guru', $u, $before, $d, $this->me());
        return ['ok' => true];
    }

    public function conflicts(Request $r)
    {
        $this->can('participant.view');
        return ['data' => IdentityConflict::with('user:id,name,email', 'candidate:id,name,email')->where('status', $r->query('status', 'menunggu'))->latest()->get()];
    }

    public function resolveConflict(Request $r, int $id)
    {
        $this->can('participant.edit');
        $c = IdentityConflict::findOrFail($id);
        $d = $r->validate(['resolution' => 'required|in:berbeda,sama_orang', 'notes' => 'required|min:5|max:500']);
        if ($d['resolution'] === 'sama_orang') {
            // Penggabungan akun tidak dilakukan otomatis; akun baru dinonaktifkan dan pemilik diarahkan memakai akun lama.
            $c->user?->forceFill(['status' => 'nonaktif'])->save();
            WorkshopParticipant::where('user_id', $c->user_id)->where('status', 'pending')->update(['status' => 'rejected', 'status_reason' => 'Identitas sama dengan akun '.$c->candidate?->email.'; gunakan akun lama.']);
        }
        $c->forceFill(['status' => 'selesai', 'handled_by' => $this->me()->id, 'resolution' => $d['resolution'].': '.$d['notes']])->save();
        AuditLog::record('konflik_identitas', $c, null, $d, $this->me());
        return $c;
    }
}
