<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\MembershipSeat;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Bab 7: kontrak langganan, seat, aktivasi, perpanjangan, entitlement, token offline. */
class Memberships
{
    public const STATUSES = ['pending' => 'Menunggu', 'trial' => 'Trial', 'active' => 'Aktif', 'expired' => 'Berakhir', 'suspended' => 'Ditangguhkan', 'cancelled' => 'Dibatalkan'];
    public const FUNDING = ['mandiri' => 'Mandiri (guru)', 'bos' => 'Dana BOS (perlu validasi)', 'apbd' => 'APBD', 'apbn' => 'APBN', 'sponsor' => 'Sponsor/CSR', 'pt_sen' => 'PT SEN'];

    public function create(array $d, User $actor): Membership
    {
        $plan = MembershipPlan::findOrFail($d['plan_id']);
        $start = Carbon::parse($d['period_start'])->startOfDay();
        $months = (int) ($d['months'] ?? $plan->duration_months);
        $m = DB::transaction(function () use ($d, $plan, $start, $months, $actor) {
            $seq = Membership::lockForUpdate()->whereYear('created_at', now()->year)->count() + 1;
            return Membership::create([
                'number' => 'KTR/'.now()->format('Y').'/'.str_pad((string) $seq, 4, '0', STR_PAD_LEFT).'-'.Str::upper(Str::random(3)),
                'plan_id' => $plan->id, 'payer_org_id' => $d['payer_org_id'] ?? null, 'payer_user_id' => $d['payer_user_id'] ?? null,
                'school_id' => $d['school_id'] ?? null, 'funding_source' => $d['funding_source'], 'period_start' => $start->toDateString(),
                'period_end' => $start->copy()->addMonthsNoOverflow($months)->subDay()->toDateString(),
                'price' => $d['price'] ?? $plan->price, 'seat_limit' => (int) ($d['seat_limit'] ?? $plan->default_seats),
                'workshop_id' => $d['workshop_id'] ?? null, 'status' => $plan->type === 'trial' ? 'trial' : 'pending',
                'auto_renew' => false, 'notes' => $d['notes'] ?? null, 'renewed_from_id' => $d['renewed_from_id'] ?? null,
            ]);
        });
        AuditLog::record('kontrak_dibuat', $m, null, $m->only(['number', 'plan_id', 'funding_source', 'period_start', 'period_end', 'price', 'seat_limit']), $actor);
        return $m;
    }

    /** MEM-05: aktivasi hanya bila pembayaran terverifikasi lunas atau persetujuan kontrak yang sah. */
    public function activate(Membership $m, ?User $actor, ?string $approvalRef = null, bool $viaPayment = false): Membership
    {
        if (! in_array($m->status, ['pending', 'trial', 'suspended'], true)) {
            abort(422, 'Kontrak berstatus '.(self::STATUSES[$m->status] ?? $m->status).' tidak dapat diaktifkan.');
        }
        $paid = $m->invoices()->where('status', 'paid')->exists();
        $free = in_array($m->plan->type, ['free', 'trial'], true) || bccomp_safe($m->price, '0') === 0;
        if (! $viaPayment && ! $paid && ! $free && ! $approvalRef) {
            abort(422, 'Aktivasi memerlukan invoice lunas terverifikasi atau nomor persetujuan kontrak yang sah.');
        }
        $before = ['status' => $m->status];
        $m->forceFill(['status' => 'active', 'approved_by' => $actor?->id, 'approved_at' => now(), 'approval_ref' => $approvalRef ?? $m->approval_ref])->save();
        AuditLog::record('kontrak_aktif', $m, $before, ['status' => 'active', 'dasar' => $viaPayment ? 'pembayaran' : ($approvalRef ? 'persetujuan '.$approvalRef : ($paid ? 'invoice lunas' : 'gratis'))], $actor);
        return $m;
    }

    public function setStatus(Membership $m, string $to, string $reason, User $actor): Membership
    {
        $allowed = ['active' => ['suspended', 'cancelled'], 'suspended' => ['cancelled'], 'pending' => ['cancelled'], 'trial' => ['cancelled']];
        if (! in_array($to, $allowed[$m->status] ?? [], true)) {
            abort(422, 'Perubahan status tidak diizinkan.');
        }
        $before = ['status' => $m->status];
        $m->forceFill(['status' => $to])->save();
        AuditLog::record('kontrak_status', $m, $before, ['status' => $to, 'alasan' => $reason], $actor);
        return $m;
    }

    private function activeSeatCount(int $membershipId, string $onOrAfter): int
    {
        return MembershipSeat::where('membership_id', $membershipId)->where('valid_to', '>=', $onOrAfter)->count();
    }

    /** MEM-03: seat aktif tidak boleh melebihi kontrak (row lock). */
    public function allocate(Membership $m, User $user, ?string $from, User $actor): MembershipSeat
    {
        return DB::transaction(function () use ($m, $user, $from, $actor) {
            $m = Membership::lockForUpdate()->findOrFail($m->id);
            if (in_array($m->status, ['expired', 'cancelled'], true)) {
                abort(422, 'Kontrak sudah tidak berlaku.');
            }
            $from = max(Carbon::parse($from ?? now())->toDateString(), $m->period_start->toDateString());
            if ($from > $m->period_end->toDateString()) {
                abort(422, 'Tanggal mulai seat di luar periode kontrak.');
            }
            if (MembershipSeat::where('membership_id', $m->id)->where('user_id', $user->id)->where('valid_to', '>=', $from)->exists()) {
                abort(409, 'Pengguna sudah memiliki seat pada kontrak ini.');
            }
            if ($this->activeSeatCount($m->id, $from) >= $m->seat_limit) {
                abort(422, "Seat kontrak sudah penuh ({$m->seat_limit}).");
            }
            $s = MembershipSeat::create(['membership_id' => $m->id, 'user_id' => $user->id, 'valid_from' => $from, 'valid_to' => $m->period_end->toDateString(), 'actor_id' => $actor->id]);
            AuditLog::record('seat_dialokasikan', $s, null, ['kontrak' => $m->number, 'user' => $user->uuid, 'dari' => $from], $actor);
            return $s;
        });
    }

    /** Transfer seat dengan tanggal efektif; histori seat lama tetap tersimpan. */
    public function transfer(MembershipSeat $seat, User $to, string $effective, string $reason, User $actor): MembershipSeat
    {
        return DB::transaction(function () use ($seat, $to, $effective, $reason, $actor) {
            $m = Membership::lockForUpdate()->findOrFail($seat->membership_id);
            $seat = MembershipSeat::lockForUpdate()->findOrFail($seat->id);
            $eff = Carbon::parse($effective)->toDateString();
            if ($eff <= $seat->valid_from->toDateString() || $eff > $seat->valid_to->toDateString()) {
                abort(422, 'Tanggal efektif transfer harus di dalam masa seat dan setelah tanggal mulainya.');
            }
            if ($seat->user_id === $to->id) {
                abort(422, 'Penerima sama dengan pemegang seat.');
            }
            if (MembershipSeat::where('membership_id', $m->id)->where('user_id', $to->id)->where('valid_to', '>=', $eff)->exists()) {
                abort(409, 'Penerima sudah memiliki seat pada kontrak ini.');
            }
            $oldTo = $seat->valid_to->toDateString();
            $seat->forceFill(['valid_to' => Carbon::parse($eff)->subDay()->toDateString(), 'end_reason' => 'transfer: '.$reason])->save();
            $new = MembershipSeat::create(['membership_id' => $m->id, 'user_id' => $to->id, 'valid_from' => $eff, 'valid_to' => $oldTo, 'transferred_from_id' => $seat->id, 'actor_id' => $actor->id]);
            AuditLog::record('seat_ditransfer', $new, ['user_id' => $seat->user_id], ['user_id' => $to->id, 'efektif' => $eff, 'alasan' => $reason], $actor);
            return $new;
        });
    }

    public function endSeat(MembershipSeat $seat, string $date, string $reason, User $actor): MembershipSeat
    {
        $d = Carbon::parse($date)->toDateString();
        if ($d < $seat->valid_from->toDateString()) {
            $d = $seat->valid_from->toDateString();
        }
        $before = ['valid_to' => $seat->valid_to->toDateString()];
        $seat->forceFill(['valid_to' => $d, 'end_reason' => $reason])->save();
        AuditLog::record('seat_diakhiri', $seat, $before, ['valid_to' => $d, 'alasan' => $reason], $actor);
        return $seat;
    }

    /** MEM-06: perpanjangan membuat kontrak baru (tidak menimpa histori), tidak otomatis untuk pemerintah. */
    public function renew(Membership $m, array $d, User $actor): Membership
    {
        if (empty($d['approval_ref']) && in_array($m->funding_source, ['apbd', 'apbn', 'bos'], true)) {
            abort(422, 'Perpanjangan kontrak institusi pemerintah memerlukan nomor persetujuan.');
        }
        if (Membership::where('renewed_from_id', $m->id)->whereNotIn('status', ['cancelled'])->exists()) {
            abort(409, 'Kontrak ini sudah memiliki perpanjangan.');
        }
        $new = $this->create([
            'plan_id' => $d['plan_id'] ?? $m->plan_id, 'payer_org_id' => $m->payer_org_id, 'payer_user_id' => $m->payer_user_id, 'school_id' => $m->school_id,
            'funding_source' => $d['funding_source'] ?? $m->funding_source, 'period_start' => $m->period_end->copy()->addDay()->toDateString(),
            'months' => $d['months'] ?? 12, 'price' => $d['price'] ?? $m->plan->price, 'seat_limit' => $d['seat_limit'] ?? $m->seat_limit,
            'renewed_from_id' => $m->id, 'notes' => 'Perpanjangan '.$m->number.(! empty($d['approval_ref']) ? ' · persetujuan '.$d['approval_ref'] : ''),
        ], $actor);
        if (! empty($d['approval_ref'])) {
            $new->forceFill(['approval_ref' => $d['approval_ref']])->save();
        }
        AuditLog::record('kontrak_diperpanjang', $m, null, ['kontrak_baru' => $new->number, 'persetujuan' => $d['approval_ref'] ?? null], $actor);
        return $new;
    }

    /** Dipanggil scheduler: kontrak lewat periode → expired. Seat kontrak lanjutan dibuat ulang bila disetujui. */
    public function expireDue(): int
    {
        $n = 0;
        foreach (Membership::whereIn('status', ['active', 'trial'])->where('period_end', '<', now()->toDateString())->get() as $m) {
            $m->forceFill(['status' => 'expired'])->save();
            AuditLog::record('kontrak_berakhir', $m, ['status' => 'active'], ['status' => 'expired'], null);
            $n++;
        }
        return $n;
    }

    /** Seat aktif hari ini (kontrak aktif/trial & tanggal seat mencakup hari ini). */
    public function activeSeats(User $u, ?string $date = null)
    {
        $d = $date ?? now()->toDateString();
        return MembershipSeat::with('membership.plan')->where('user_id', $u->id)->where('valid_from', '<=', $d)->where('valid_to', '>=', $d)
            ->whereHas('membership', fn ($q) => $q->whereIn('status', ['active', 'trial'])->where('period_start', '<=', $d)->where('period_end', '>=', $d))->get();
    }

    /** GET /memberships/me: hak layanan, kedaluwarsa, batas, kebijakan offline. */
    public function entitlements(User $u): array
    {
        $seats = $this->activeSeats($u);
        $features = [];
        $ai = 0;
        $expiry = null;
        $plans = [];
        foreach ($seats as $s) {
            $p = $s->membership->plan;
            $features = array_values(array_unique(array_merge($features, (array) ($p->features ?? []))));
            $ai = max($ai, (int) $p->ai_quota);
            $end = min($s->valid_to->toDateString(), $s->membership->period_end->toDateString());
            $expiry = $expiry ? max($expiry, $end) : $end;
            $plans[] = ['plan' => $p->code, 'name' => $p->name, 'contract' => $s->membership->number, 'status' => $s->membership->status, 'valid_to' => $end];
        }
        $active = count($seats) > 0;
        $offlineExp = $active ? min(now()->addDays(config('hub.offline_token_days'))->timestamp, Carbon::parse($expiry)->endOfDay()->timestamp) : null;
        $claims = ['sub' => $u->uuid, 'features' => $features, 'ai_quota' => $ai, 'exp' => $offlineExp, 'grace_days' => config('hub.offline_grace_days'), 'iat' => time()];
        return [
            'user' => ['uuid' => $u->uuid, 'name' => $u->name],
            'active' => $active,
            'expires_on' => $expiry,
            'expiring_soon' => $expiry && Carbon::parse($expiry)->lte(now()->addDays(30)),
            'features' => $features,
            'limits' => ['ai_quota_per_month' => $ai],
            'plans' => $plans,
            'export_own_content' => true, // MEM-08
            'offline_policy' => ['token_days' => config('hub.offline_token_days'), 'grace_days' => config('hub.offline_grace_days'), 'revocation' => 'berlaku saat sinkronisasi atau token kedaluwarsa'],
            'offline_token' => $active ? self::signToken($claims) : null,
        ];
    }

    public static function signToken(array $claims): string
    {
        $b = fn ($s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
        $h = $b(json_encode(['alg' => 'HS256', 'typ' => 'HUB-ENT']));
        $p = $b(json_encode($claims));
        $key = hash('sha256', 'hub-entitlement|'.config('app.key'), true);
        return "$h.$p.".$b(hash_hmac('sha256', "$h.$p", $key, true));
    }

    public static function verifyToken(string $token): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            return null;
        }
        $key = hash('sha256', 'hub-entitlement|'.config('app.key'), true);
        $sig = rtrim(strtr(base64_encode(hash_hmac('sha256', $parts[0].'.'.$parts[1], $key, true)), '+/', '-_'), '=');
        if (! hash_equals($sig, $parts[2])) {
            return null;
        }
        $c = json_decode(base64_decode(strtr($parts[1], '-_', '+/')), true);
        if (! $c || ! $c['exp'] || $c['exp'] + $c['grace_days'] * 86400 < time()) {
            return null;
        }
        return $c;
    }

    public function check(User $u, string $feature): bool
    {
        return in_array($feature, $this->entitlements($u)['features'], true);
    }
}

function bccomp_safe($a, $b): int
{
    return \App\Support\Money::cents($a) <=> \App\Support\Money::cents($b);
}
