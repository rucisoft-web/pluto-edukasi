<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Alert;
use App\Models\ApiToken;
use App\Models\AuditLog;
use App\Models\FollowUpTask;
use App\Models\IdentityConflict;
use App\Models\InboxNotification;
use App\Models\Payment;
use App\Models\SchoolRequest;
use App\Models\SupportTicket;
use App\Models\WorkshopParticipant;
use App\Services\Analytics;
use App\Services\Billing;
use App\Services\Crm;
use App\Services\Memberships;
use App\Services\MasterData;
use App\Services\Reports;
use App\Services\Workshops;
use App\Support\Perm;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class MeController extends Controller
{
    public function profile()
    {
        $u = $this->me();
        $counts = [];
        if (Perm::can($u, 'participant.edit')) {
            $counts['verifikasi'] = WorkshopParticipant::where('status', 'pending')->count() + SchoolRequest::where('status', 'menunggu')->count() + IdentityConflict::where('status', 'menunggu')->count();
        }
        if (Perm::can($u, 'crm.view')) {
            $counts['alerts'] = Alert::whereIn('status', ['baru', 'perlu_evaluasi'])->count();
        }
        if (Perm::can($u, 'support.view')) {
            $counts['tickets'] = SupportTicket::whereIn('status', ['open', 'in_progress'])->count();
        }
        if (Perm::can($u, 'billing.edit')) {
            $counts['payments'] = Payment::where('status', 'pending')->count();
        }
        if (Perm::can($u, 'cms.inquiry')) {
            $counts['inquiries'] = \App\Models\CmsInquiry::where('status', 'baru')->count();
        }
        $counts['tasks'] = FollowUpTask::where('assigned_to', $u->id)->whereIn('status', ['assigned', 'in_progress', 'reopened'])->count();
        $counts['inbox'] = InboxNotification::where('user_id', $u->id)->whereNull('read_at')->count();
        $sc = $this->scope();
        return [
            'user' => ['id' => $u->id, 'uuid' => $u->uuid, 'name' => $u->name, 'email' => $u->email, 'kind' => $u->kind, 'role' => $u->role, 'role_label' => $u->roleLabel(),
                'organization' => $u->organization?->name, 'mfa' => (bool) $u->mfa_enabled_at, 'marketing_opt_out' => $u->marketing_opt_out,
                'school' => $u->isTeacher() ? $u->schoolAt()?->only(['id', 'name', 'npsn']) : null],
            'perms' => Perm::list($u),
            'scope' => ['all' => $sc->all, 'rows' => $sc->describe(), 'detail' => $sc->has('detail'), 'followup' => $sc->has('followup'), 'export' => $sc->has('export')],
            'counts' => $counts,
            'labels' => [
                'workshop' => Workshops::STATUSES, 'participant' => Workshops::P_STATUSES, 'membership' => Memberships::STATUSES, 'funding' => Memberships::FUNDING,
                'invoice' => Billing::STATUSES, 'levels' => MasterData::LEVELS, 'rules' => Crm::RULES, 'task' => Crm::TASK_STATUSES, 'activity' => Analytics::CLASSES,
                'reports' => array_map(fn ($x) => $x[0], Reports::TYPES),
            ],
            'config' => [
                'maps_key' => config('hub.google_maps_browser_key'), 'geocode_enabled' => (bool) config('hub.google_maps_server_key'),
                'studio_url' => config('hub.studio_url'), 'kelas_url' => config('hub.kelas_url'), 'marketplace_url' => config('hub.marketplace_url'),
                'demo' => (bool) config('hub.demo_login'),
            ],
        ];
    }

    public function inbox()
    {
        $u = $this->me();
        return ['data' => InboxNotification::where('user_id', $u->id)->latest()->limit(50)->get()];
    }

    public function readInbox(int $id)
    {
        InboxNotification::where('user_id', $this->me()->id)->whereKey($id)->update(['read_at' => now()]);
        return ['ok' => true];
    }

    public function readAll()
    {
        InboxNotification::where('user_id', $this->me()->id)->whereNull('read_at')->update(['read_at' => now()]);
        return ['ok' => true];
    }

    public function password(Request $r)
    {
        $d = $r->validate(['current' => 'required', 'password' => 'required|min:10|confirmed']);
        $u = $this->me();
        if (! Hash::check($d['current'], $u->password)) {
            abort(422, 'Kata sandi lama salah.');
        }
        $u->forceFill(['password' => $d['password']])->save();
        AuditLog::record('ganti_sandi', $u, null, null, $u);
        return ['ok' => true];
    }

    public function preferences(Request $r)
    {
        $u = $this->me();
        $u->forceFill(['marketing_opt_out' => $r->boolean('marketing_opt_out')])->save();
        AuditLog::record('preferensi_komunikasi', $u, null, ['opt_out_pemasaran' => $u->marketing_opt_out], $u);
        return ['ok' => true];
    }

    /** Token API pribadi (untuk integrasi/akses API v1 pejabat). Tampil sekali. */
    public function tokens()
    {
        return ['data' => ApiToken::where('user_id', $this->me()->id)->where('kind', 'user')->latest()->get(['id', 'name', 'last_used_at', 'expires_at', 'revoked_at', 'created_at'])];
    }

    public function createToken(Request $r)
    {
        $d = $r->validate(['name' => 'required|max:80', 'days' => 'nullable|integer|min:1|max:365']);
        $raw = 'hub_'.Str::random(40);
        $t = ApiToken::create(['user_id' => $this->me()->id, 'name' => $d['name'], 'kind' => 'user', 'token_hash' => hash('sha256', $raw), 'expires_at' => now()->addDays($d['days'] ?? 90), 'created_by' => $this->me()->id]);
        AuditLog::record('token_dibuat', $t, null, ['nama' => $t->name], $this->me());
        return ['token' => $raw, 'id' => $t->id];
    }

    public function revokeToken(int $id)
    {
        $t = ApiToken::where('user_id', $this->me()->id)->findOrFail($id);
        $t->forceFill(['revoked_at' => now()])->save();
        AuditLog::record('token_dicabut', $t, null, null, $this->me());
        return ['ok' => true];
    }
}
