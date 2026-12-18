<?php

namespace App\Http\Middleware;

use App\Support\Perm;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Sesi web: wajib MFA terverifikasi untuk akun internal/pemerintah (SEC-01), pejabat wajib penugasan aktif (GOV-04),
 * dan jenis portal sesuai jenis akun. Parameter: internal | gov | teacher | eo | any | perm:ability
 */
class Portal
{
    public function handle(Request $r, Closure $next, string ...$need)
    {
        $u = Auth::user();
        if (! $u || $u->status !== 'aktif') {
            Auth::guard('web')->logout();
            return $r->expectsJson() ? abort(401, 'Sesi berakhir.') : redirect('/masuk');
        }
        if ($u->requiresMfa() && ! $r->session()->get('mfa_ok')) {
            return $r->expectsJson() ? abort(401, 'Verifikasi MFA diperlukan.') : redirect($u->mfa_enabled_at ? '/mfa' : '/mfa/atur');
        }
        if ($u->isGov() && ! $u->activeAssignments()->exists()) {
            Auth::guard('web')->logout();
            $r->session()->invalidate();
            return $r->expectsJson() ? abort(401, 'Penugasan jabatan tidak aktif.') : redirect('/masuk')->withErrors(['email' => 'Penugasan jabatan Anda tidak aktif.']);
        }
        foreach ($need as $n) {
            $ok = match (true) {
                $n === 'any' => true,
                $n === 'internal' => $u->isInternal(),
                $n === 'gov' => $u->isGov() || $u->isInternal(),
                $n === 'govonly' => $u->isGov(),
                $n === 'teacher' => $u->isTeacher(),
                $n === 'eo' => $u->isEo() || $u->isInternal(),
                $n === 'app' => ! $u->isGov(),
                str_starts_with($n, 'perm:') => Perm::can($u, substr($n, 5)),
                default => false,
            };
            if (! $ok) {
                if (! $r->expectsJson() && $u->isGov()) {
                    return redirect('/pemerintah');
                }
                if (! $r->expectsJson() && $n === 'gov') {
                    return redirect('/app');
                }
                abort(403, 'Anda tidak memiliki akses ke bagian ini.');
            }
        }
        return $next($r);
    }
}
