<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ApiToken;
use App\Models\AuditLog;
use App\Models\DataSharingAgreement;
use App\Models\GovernmentAccessScope;
use App\Models\GovernmentAssignment;
use App\Models\Organization;
use App\Models\User;
use App\Services\Scope;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Pengguna internal, pejabat pemerintah (GOV-01/04), token integrasi, perjanjian berbagi data, pengaturan, audit. */
class AdminController extends Controller
{
    public const GOV_ROLES = ['gubernur' => 'Gubernur', 'bupati' => 'Bupati/Wali Kota', 'dinas_provinsi' => 'Dinas Pendidikan Provinsi/Cabang', 'dinas_kabkota' => 'Dinas Pendidikan Kab/Kota', 'pengawas' => 'Pengawas', 'kepala_sekolah' => 'Kepala sekolah'];

    public function users(Request $r)
    {
        $this->can('admin.users');
        $q = User::with('organization:id,name')->whereIn('kind', explode(',', $r->query('kind', 'internal')));
        if ($r->filled('q')) {
            $q->where(fn ($x) => $x->where('name', 'like', '%'.$r->query('q').'%')->orWhere('email', 'like', '%'.$r->query('q').'%'));
        }
        return $this->page($q->orderBy('name'), $r, fn ($u) => $u->only(['id', 'uuid', 'name', 'email', 'kind', 'role', 'status', 'last_login_at', 'mfa_enabled_at']) + ['organization' => $u->organization?->name, 'role_label' => $u->roleLabel()]);
    }

    public function saveUser(Request $r, ?int $id = null)
    {
        $this->can('admin.users');
        $u = $id ? User::findOrFail($id) : new User;
        $d = $r->validate(['name' => 'required|max:150', 'email' => ['required', 'email', Rule::unique('users')->ignore($u->id)], 'kind' => 'required|in:internal,pemerintah,eo',
            'role' => 'required_if:kind,internal|nullable|in:superadmin,program,finance,support,content,analyst', 'organization_id' => 'nullable|exists:organizations,id', 'status' => 'required|in:aktif,nonaktif', 'password' => 'nullable|min:10']);
        $before = $u->exists ? $u->only(['name', 'email', 'kind', 'role', 'status', 'organization_id']) : null;
        $u->fill(['name' => $d['name'], 'email' => $d['email'], 'kind' => $d['kind'], 'role' => $d['kind'] === 'internal' ? $d['role'] : ($d['kind'] === 'pemerintah' ? 'pejabat' : 'eo'),
            'organization_id' => $d['organization_id'] ?? null, 'status' => $d['status']]);
        if (! empty($d['password'])) {
            $u->password = $d['password'];
        }
        $u->email_verified_at = $u->email_verified_at ?? now();
        $u->save();
        if ($d['status'] === 'nonaktif') {
            $this->revokeAccess($u);
        }
        AuditLog::record($before ? 'pengguna_diubah' : 'pengguna_dibuat', $u, $before, $u->only(['name', 'email', 'kind', 'role', 'status', 'organization_id']), $this->me()); // SEC-01 audit perubahan role
        Scope::forget();
        return $u;
    }

    public function resetMfa(int $id)
    {
        $this->can('admin.users');
        $u = User::findOrFail($id);
        $u->forceFill(['mfa_secret' => null, 'mfa_enabled_at' => null])->save();
        $this->revokeAccess($u);
        AuditLog::record('mfa_direset', $u, null, null, $this->me());
        return ['ok' => true];
    }

    /** GOV-04: cabut sesi web dan token API. */
    private function revokeAccess(User $u): void
    {
        DB::table('sessions')->where('user_id', $u->id)->delete();
        ApiToken::where('user_id', $u->id)->whereNull('revoked_at')->update(['revoked_at' => now()]);
        $u->forceFill(['remember_token' => Str::random(60)])->save();
    }

    // ---------------------------------------------------------------- Pejabat pemerintah
    public function officials(Request $r)
    {
        $this->can('admin.users');
        $users = User::where('kind', 'pemerintah')->with(['assignments' => fn ($q) => $q->with('organization:id,name', 'scopes.region:id,name', 'scopes.school:id,name', 'scopes.program:id,code')->orderByDesc('id')])->orderBy('name')->get();
        return ['data' => $users->map(fn ($u) => $u->only(['id', 'name', 'email', 'status', 'last_login_at', 'mfa_enabled_at']) + ['assignments' => $u->assignments]), 'roles' => self::GOV_ROLES];
    }

    public function saveAssignment(Request $r, int $userId)
    {
        $this->can('admin.users');
        $u = User::where('kind', 'pemerintah')->findOrFail($userId);
        $d = $r->validate([
            'organization_id' => 'required|exists:organizations,id', 'role_code' => ['required', Rule::in(array_keys(self::GOV_ROLES))], 'position_title' => 'required|max:200',
            'valid_from' => 'required|date', 'valid_to' => 'nullable|date|after_or_equal:valid_from', 'approval_ref' => 'required|max:100',
            'scopes' => 'required|array|min:1', 'scopes.*.region_id' => 'nullable|exists:regions,id', 'scopes.*.school_id' => 'nullable|exists:schools,id',
            'scopes.*.education_level' => 'nullable|in:paud,sd,smp,sma,smk,slb,nonformal', 'scopes.*.program_id' => 'nullable|exists:programs,id',
            'scopes.*.permission' => 'required|in:aggregate,detail,followup,export',
        ]);
        foreach ($d['scopes'] as $s) {
            if (empty($s['region_id']) && empty($s['school_id'])) {
                abort(422, 'Setiap scope wajib memiliki wilayah atau sekolah.');
            }
            if ($d['role_code'] === 'gubernur' && $s['permission'] === 'detail') {
                abort(422, 'Dashboard kepala daerah bersifat agregat; drill-down data guru hanya untuk petugas pembinaan.');
            }
        }
        return DB::transaction(function () use ($u, $d) {
            $a = GovernmentAssignment::create(['user_id' => $u->id, 'organization_id' => $d['organization_id'], 'role_code' => $d['role_code'], 'position_title' => $d['position_title'],
                'valid_from' => $d['valid_from'], 'valid_to' => $d['valid_to'] ?? null, 'status' => 'aktif', 'approved_by' => $this->me()->id, 'approved_at' => now(), 'approval_ref' => $d['approval_ref']]);
            foreach ($d['scopes'] as $s) {
                GovernmentAccessScope::create(['assignment_id' => $a->id, 'region_id' => $s['region_id'] ?? null, 'school_id' => $s['school_id'] ?? null, 'education_level' => $s['education_level'] ?? null, 'program_id' => $s['program_id'] ?? null, 'permission' => $s['permission']]);
            }
            AuditLog::record('penugasan_pejabat', $a, null, $d, $this->me()); // SEC-05 perubahan scope
            Scope::forget();
            return $a->load('scopes');
        });
    }

    /** GOV-04: pergantian jabatan → cabut penugasan, sesi dan token. */
    public function revokeAssignment(Request $r, int $id)
    {
        $this->can('admin.users');
        $a = GovernmentAssignment::findOrFail($id);
        $reason = $r->validate(['reason' => 'required|min:5|max:300'])['reason'];
        $a->forceFill(['status' => 'dicabut', 'revoked_at' => now(), 'revoked_reason' => $reason, 'valid_to' => now()->toDateString()])->save();
        $this->revokeAccess($a->user);
        AuditLog::record('penugasan_dicabut', $a, ['status' => 'aktif'], ['status' => 'dicabut', 'alasan' => $reason], $this->me());
        Scope::forget();
        return $a;
    }

    // ---------------------------------------------------------------- Token layanan modul
    public function serviceTokens()
    {
        $this->can('integration.manage');
        return ['data' => ApiToken::where('kind', 'service')->latest()->get()];
    }

    public function createServiceToken(Request $r)
    {
        $this->can('integration.manage');
        $d = $r->validate(['name' => 'required|max:80', 'source' => 'required|in:STUDIO,KELAS,MARKETPLACE,PLAYER']);
        $raw = 'pms_'.Str::random(48);
        $t = ApiToken::create(['name' => $d['name'], 'kind' => 'service', 'source' => $d['source'], 'token_hash' => hash('sha256', $raw), 'abilities' => ['events:write', 'entitlements:read', 'schools:read'], 'created_by' => $this->me()->id]);
        AuditLog::record('token_layanan_dibuat', $t, null, $d, $this->me());
        return ['token' => $raw, 'id' => $t->id];
    }

    public function revokeServiceToken(int $id)
    {
        $this->can('integration.manage');
        $t = ApiToken::where('kind', 'service')->findOrFail($id);
        $t->forceFill(['revoked_at' => now()])->save();
        AuditLog::record('token_layanan_dicabut', $t, null, null, $this->me());
        return $t;
    }

    // ---------------------------------------------------------------- Perjanjian berbagi data
    public function agreements()
    {
        $this->can('admin.users');
        return ['data' => DataSharingAgreement::with('organization:id,name')->orderByDesc('id')->get()];
    }

    public function saveAgreement(Request $r, ?int $id = null)
    {
        $this->can('admin.users');
        $a = $id ? DataSharingAgreement::findOrFail($id) : new DataSharingAgreement;
        $d = $r->validate(['organization_id' => 'required|exists:organizations,id', 'number' => 'nullable|max:60', 'purpose' => 'required|max:255', 'allowed_fields' => 'required|array', 'allowed_fields.*' => 'string|max:60',
            'retention_months' => 'required|integer|min:1|max:120', 'effective_from' => 'required|date', 'effective_to' => 'nullable|date', 'status' => 'required|in:draft,aktif,berakhir']);
        $before = $a->exists ? $a->toArray() : null;
        $a->fill($d)->save();
        AuditLog::record('perjanjian_data', $a, $before, $d, $this->me());
        return $a;
    }

    // ---------------------------------------------------------------- Pengaturan & audit
    public function settings()
    {
        $this->can('admin.settings');
        return ['pass_policy' => Settings::get('pass_policy'), 'activity' => Settings::get('activity'), 'alert_rules' => Settings::get('alert_rules')];
    }

    public function saveSettings(Request $r, string $key)
    {
        $this->can('admin.settings');
        abort_unless(in_array($key, ['pass_policy', 'activity', 'alert_rules'], true), 404);
        $val = $r->validate(['value' => 'required|array'])['value'];
        $before = Settings::get($key);
        Settings::put($key, $val, $this->me()->id);
        AuditLog::record('pengaturan', ['Setting', $key], $before, $val, $this->me());
        return Settings::get($key);
    }

    public function audit(Request $r)
    {
        $this->can('audit.view');
        $q = AuditLog::with('actor:id,name,email');
        foreach (['action', 'entity_type', 'entity_id', 'actor_id'] as $f) {
            if ($r->filled($f)) {
                $q->where($f, $r->query($f));
            }
        }
        if ($r->filled('q')) {
            $q->where('action', 'like', '%'.$r->query('q').'%');
        }
        return $this->page($q->orderByDesc('id'), $r, null, 50);
    }

    public function govOrganizations()
    {
        $this->can('admin.users');
        return ['data' => Organization::whereIn('type', ['dinas_provinsi', 'cabang_dinas', 'dinas_kabkota', 'pemda', 'sekolah'])->orderBy('name')->get(['id', 'name', 'type'])];
    }
}
