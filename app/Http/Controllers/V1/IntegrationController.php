<?php

namespace App\Http\Controllers\V1;

use App\Http\Controllers\Controller;
use App\Models\ApiToken;
use App\Models\AuditLog;
use App\Models\Membership;
use App\Models\Region;
use App\Models\School;
use App\Models\User;
use App\Models\Workshop;
use App\Services\Attendance;
use App\Services\Billing;
use App\Services\Geo;
use App\Services\Memberships;
use App\Services\Telemetry;
use App\Services\Workshops;
use App\Support\Perm;
use App\Support\Totp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/** Kontrak API v1 (Bab 17). Identitas aktor & scope diturunkan dari token/server. */
class IntegrationController extends Controller
{
    private function kind(): string
    {
        return app()->bound('hub.auth_kind') ? app('hub.auth_kind') : 'user';
    }

    /** POST /auth/token — token pengguna (guru/pejabat/internal). Akun internal/pemerintah wajib kode MFA. */
    public function token(Request $r)
    {
        $d = $r->validate(['email' => 'required|email', 'password' => 'required', 'mfa_code' => 'nullable|string', 'name' => 'nullable|max:80']);
        $key = 'v1-token:'.strtolower($d['email']).'|'.$r->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            abort(429, 'Terlalu banyak percobaan.');
        }
        $u = User::where('email', strtolower($d['email']))->where('status', 'aktif')->first();
        if (! $u || ! $u->password || ! Hash::check($d['password'], $u->password)) {
            RateLimiter::hit($key, 300);
            abort(401, 'Email atau kata sandi salah.');
        }
        if ($u->requiresMfa() && (! $u->mfa_secret || ! Totp::verify($u->mfa_secret, (string) ($d['mfa_code'] ?? '')))) {
            RateLimiter::hit($key, 300);
            abort(401, 'Kode MFA wajib dan harus valid.');
        }
        if ($u->isGov() && ! $u->activeAssignments()->exists()) {
            abort(401, 'Penugasan jabatan tidak aktif.');
        }
        RateLimiter::clear($key);
        $raw = 'hub_'.Str::random(40);
        $t = ApiToken::create(['user_id' => $u->id, 'name' => $d['name'] ?? 'API v1', 'kind' => 'user', 'token_hash' => hash('sha256', $raw), 'expires_at' => now()->addDays($u->isTeacher() ? 30 : 1)]);
        AuditLog::record('token_api_terbit', $t, null, ['user' => $u->uuid], $u);
        return response()->json(['access_token' => $raw, 'token_type' => 'Bearer', 'expires_at' => $t->expires_at->toIso8601String(), 'user' => ['uuid' => $u->uuid, 'kind' => $u->kind]], 201);
    }

    /** GET /schools?npsn=… — sesuai scope; pagination. */
    public function schools(Request $r)
    {
        $q = School::query()->with('region:id,name,code');
        if ($this->kind() === 'user') {
            $u = $this->me();
            if ($u->isTeacher()) {
                abort(403, 'Pencarian master sekolah bukan untuk akun guru.');
            }
            $this->scope()->schools($q, 'aggregate');
        }
        if ($r->filled('npsn')) {
            $q->where('npsn', $r->query('npsn'));
        }
        if ($r->filled('q')) {
            $q->where('name', 'like', '%'.$r->query('q').'%');
        }
        if ($r->filled('region_code')) {
            $q->whereIn('region_id', Region::descendantIds(Region::where('code', $r->query('region_code'))->pluck('id')->all()));
        }
        return $this->page($q->orderBy('name'), $r, fn ($s) => ['id' => $s->id, 'npsn' => $s->npsn, 'name' => $s->name, 'level' => $s->level, 'ownership' => $s->ownership,
            'region' => $s->region?->only(['code', 'name']), 'address' => $s->address, 'location' => $s->location_status === 'verified' ? ['lat' => $s->lat, 'lng' => $s->lng] : null]);
    }

    public function geocode(Request $r, int $id)
    {
        Perm::authorize($this->me(), 'gis.edit');
        $req = app(Geo::class)->geocode(School::findOrFail($id), $this->me(), $r->input('address'));
        return ['request_id' => $req->id, 'status' => $req->status, 'candidates' => $req->candidates ?? [], 'message' => $req->error, 'requires_confirmation' => true];
    }

    /** POST /workshops/{id}/register — profil terverifikasi; 201 atau 409. */
    public function register(Request $r, int $id)
    {
        $u = $this->me();
        if (! $u->isTeacher() || ! $u->email_verified_at) {
            abort(403, 'Hanya akun guru terverifikasi yang dapat mendaftar.');
        }
        $w = Workshop::findOrFail($id);
        $p = app(Workshops::class)->register($w, $u, $u->schoolAt(), $r->only(['position', 'grade_subject']), 'api', $u);
        return response()->json(['participant_id' => $p->id, 'status' => $p->status, 'waitlist_no' => $p->waitlist_no], 201);
    }

    public function checkIn(Request $r)
    {
        $u = $this->me();
        abort_unless($u->isTeacher(), 403, 'Hanya peserta yang dapat check-in.');
        return app(Attendance::class)->checkIn((string) $r->validate(['session_token' => 'required|string'])['session_token'], $u);
    }

    /** GET /memberships/me — untuk token pengguna; token layanan boleh menanyakan ?user_uuid=. */
    public function membershipsMe(Request $r)
    {
        if ($this->kind() === 'service') {
            $u = User::where('uuid', (string) $r->query('user_uuid'))->firstOrFail();
        } else {
            $u = $this->me();
        }
        return app(Memberships::class)->entitlements($u);
    }

    public function renew(Request $r, int $id)
    {
        $u = $this->me();
        Perm::authorize($u, 'membership.edit');
        Perm::authorize($u, 'billing.edit'); // finance authorized
        $d = $r->validate(['approval_ref' => 'nullable|max:100', 'months' => 'required|integer|min:1|max:60', 'price' => 'nullable|numeric|min:0', 'seat_limit' => 'nullable|integer|min:1']);
        $m = app(Memberships::class)->renew(Membership::findOrFail($id), $d, $u);
        return response()->json(['id' => $m->id, 'number' => $m->number, 'status' => $m->status, 'period_start' => $m->period_start->toDateString(), 'period_end' => $m->period_end->toDateString()], 201);
    }

    /** POST /events/batch — maks 500; accepted/duplicate/rejected per UUID. */
    public function events(Request $r)
    {
        $events = $r->input('events');
        if (! is_array($events)) {
            abort(422, 'Field events wajib berupa array.');
        }
        $t = app('hub.token');
        $ctx = $t->kind === 'service' ? ['kind' => 'service', 'source' => $t->source] : ['kind' => 'user', 'source' => strtoupper((string) $r->input('source', 'STUDIO')), 'user' => $this->me()];
        $res = app(Telemetry::class)->ingest($events, $ctx);
        return ['results' => $res, 'summary' => array_count_values(array_column($res, 'status'))];
    }

    /** POST /player/sync — kredensial perangkat, batch_id, events; ack per event. */
    public function playerSync(Request $r)
    {
        $d = $r->validate(['batch_id' => 'required|string|max:64', 'events' => 'present|array']);
        return app(Telemetry::class)->playerSync(app('hub.device'), $d['batch_id'], $d['events']);
    }

    /** Webhook gateway pembayaran (P1) — signature HMAC wajib; idempoten. */
    public function paymentWebhook(Request $r, string $provider)
    {
        $res = app(Billing::class)->webhook(substr(preg_replace('/[^a-z0-9_]/', '', strtolower($provider)), 0, 30), $r->getContent(), $r->header('X-Signature'));
        return response()->json($res, 200);
    }
}
