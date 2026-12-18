<?php

namespace App\Http\Middleware;

use App\Models\ApiToken;
use App\Models\PlayerDevice;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * API v1: "Authorization: Bearer …"
 *  hub_… token pengguna (guru/pejabat/internal) · pms_… token layanan modul (Studio/Kelas/Marketplace) · pmd_… kredensial perangkat Player.
 * Token pejabat yang dicabut / akun nonaktif / penugasan berakhir langsung ditolak (GOV-04).
 */
class BearerToken
{
    public function handle(Request $r, Closure $next, string $kinds = 'user,service,device')
    {
        $allowed = explode(',', $kinds);
        $raw = (string) $r->bearerToken();
        $deny = fn (string $msg, int $st = 401) => abort($st, $msg);
        if ($raw === '') {
            $deny('Token tidak ada.');
        }
        $hash = hash('sha256', $raw);
        if (str_starts_with($raw, 'pmd_') && in_array('device', $allowed, true)) {
            $d = PlayerDevice::where('credential_hash', $hash)->first();
            if (! $d || $d->status !== 'aktif') {
                $deny('Kredensial perangkat tidak berlaku.');
            }
            app()->instance('hub.device', $d);
            app()->instance('hub.auth_kind', 'device');
            return $next($r);
        }
        $t = ApiToken::with('user')->where('token_hash', $hash)->first();
        if (! $t || $t->revoked_at || ($t->expires_at && $t->expires_at->isPast())) {
            $deny('Token tidak berlaku atau sudah dicabut.');
        }
        if (! in_array($t->kind, $allowed, true)) {
            $deny('Jenis token tidak diizinkan untuk endpoint ini.', 403);
        }
        if ($t->kind === 'user') {
            $u = $t->user;
            if (! $u || $u->status !== 'aktif') {
                $deny('Akun tidak aktif.', 401);
            }
            if ($u->isGov() && ! $u->activeAssignments()->exists()) {
                $deny('Penugasan jabatan tidak aktif. Token tidak berlaku.', 401);
            }
            Auth::setUser($u);
        }
        if (! $t->last_used_at || $t->last_used_at->lt(now()->subMinutes(5))) {
            $t->forceFill(['last_used_at' => now()])->save();
        }
        app()->instance('hub.token', $t);
        app()->instance('hub.auth_kind', $t->kind);
        return $next($r);
    }
}
