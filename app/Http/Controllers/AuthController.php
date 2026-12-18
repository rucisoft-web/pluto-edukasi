<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use App\Models\UserSession;
use App\Services\Telemetry;
use App\Support\Totp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;

class AuthController extends Controller
{
    public function showLogin()
    {
        return view('auth.login', ['demo' => $this->demoAccounts()]);
    }

    private function demoAccounts(): ?array
    {
        if (! config('hub.demo_login')) {
            return null;
        }
        $users = User::with('organization')->where('status', 'aktif')->where(function ($q) {
            foreach (config('hub.demo_domains') as $d) {
                $q->orWhere('email', 'like', '%@'.$d);
            }
        })->where(fn ($q) => $q->where('kind', '!=', 'guru')->orWhereHas('participations'))->orderBy('kind')->orderBy('id')->get();
        if ($users->isEmpty()) {
            return null;
        }
        $groups = ['internal' => 'Tim PT SEN', 'pemerintah' => 'Pemerintah', 'guru' => 'Guru', 'eo' => 'Event Organizer'];
        $rows = [];
        $perDomain = [];
        foreach ($users as $u) {
            // Guru: paling banyak 3 contoh per domain (Bandung, Jakarta Utara, Bengkulu, sekolah ekosistem)
            if ($u->isTeacher()) {
                $dom = substr($u->email, strpos($u->email, '@'));
                if (($perDomain[$dom] = ($perDomain[$dom] ?? 0) + 1) > 3) {
                    continue;
                }
            }
            $note = match ($u->kind) {
                'internal' => User::INTERNAL_ROLES[$u->role] ?? $u->role,
                'pemerintah' => $u->roleLabel(),
                'guru' => ($u->schoolAt()?->name ?? 'Guru').' · '.($u->participations()->with('workshop')->latest('id')->first()?->workshop?->code ?? 'belum ikut workshop'),
                default => $u->organization?->name ?? '',
            };
            $rows[] = ['role' => $u->kind === 'guru' ? 'guru' : $u->kind, 'name' => $u->name, 'email' => $u->email, 'note' => $note];
        }
        $roles = [];
        foreach ($groups as $k => $l) {
            $n = count(array_filter($rows, fn ($r) => $r['role'] === $k));
            if ($n) {
                $roles[] = ['key' => $k, 'label' => $l, 'count' => $n];
            }
        }
        return ['roles' => $roles, 'accounts' => $rows, 'password' => config('hub.demo_password')];
    }

    public function login(Request $r)
    {
        $data = $r->validate(['email' => 'required|email', 'password' => 'required']);
        if (! Auth::attempt(['email' => strtolower($data['email']), 'password' => $data['password'], 'status' => 'aktif'])) {
            AuditLog::record('masuk_gagal', ['User', null], null, ['email' => strtolower($data['email'])], null);
            return back()->withErrors(['email' => 'Email atau kata sandi salah, atau akun tidak aktif.'])->onlyInput('email');
        }
        $r->session()->regenerate();
        $u = Auth::user();
        if ($u->isGov() && ! $u->activeAssignments()->exists()) {
            Auth::logout();
            return back()->withErrors(['email' => 'Penugasan jabatan Anda belum aktif atau sudah berakhir.'])->onlyInput('email');
        }
        if ($u->requiresMfa()) {
            $r->session()->put('mfa_ok', false);
            return redirect($u->mfa_enabled_at ? '/mfa' : '/mfa/atur');
        }
        return $this->finish($r, $u);
    }

    private function finish(Request $r, User $u)
    {
        $u->forceFill(['last_login_at' => now()])->save();
        Telemetry::recordLogin($u, $r->session()->getId());
        AuditLog::record('masuk', $u, null, ['mfa' => $u->requiresMfa()], $u);
        return redirect()->intended($u->isGov() ? '/pemerintah' : '/app');
    }

    private function isDemo(User $u): bool
    {
        if (! config('hub.demo_mfa_hint')) {
            return false;
        }
        foreach (config('hub.demo_domains') as $d) {
            if (str_ends_with($u->email, '@'.$d)) {
                return true;
            }
        }
        return false;
    }

    public function showMfa(Request $r)
    {
        $u = Auth::user();
        if (! $u->requiresMfa() || $r->session()->get('mfa_ok')) {
            return redirect($u->isGov() ? '/pemerintah' : '/app');
        }
        if (! $u->mfa_enabled_at) {
            return redirect('/mfa/atur');
        }
        return view('auth.mfa', ['user' => $u, 'setup' => false, 'hint' => $this->isDemo($u) ? Totp::code($u->mfa_secret) : null]);
    }

    public function verifyMfa(Request $r)
    {
        $u = Auth::user();
        $key = 'mfa:'.$u->id;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return back()->withErrors(['code' => 'Terlalu banyak percobaan. Coba lagi dalam '.RateLimiter::availableIn($key).' detik.']);
        }
        if (! $u->mfa_secret || ! Totp::verify($u->mfa_secret, (string) $r->input('code'))) {
            RateLimiter::hit($key, 300);
            AuditLog::record('mfa_gagal', $u, null, null, $u);
            return back()->withErrors(['code' => 'Kode tidak cocok. Pastikan jam ponsel tepat lalu coba lagi.']);
        }
        RateLimiter::clear($key);
        $r->session()->put('mfa_ok', true);
        return $this->finish($r, $u);
    }

    public function showSetup(Request $r)
    {
        $u = Auth::user();
        if (! $u->requiresMfa() || $u->mfa_enabled_at) {
            return redirect('/mfa');
        }
        $secret = $r->session()->get('mfa_new') ?: Totp::secret();
        $r->session()->put('mfa_new', $secret);
        return view('auth.mfa', ['user' => $u, 'setup' => true, 'secret' => $secret, 'uri' => Totp::uri($secret, $u->email), 'hint' => $this->isDemo($u) ? Totp::code($secret) : null]);
    }

    public function confirmSetup(Request $r)
    {
        $u = Auth::user();
        $secret = (string) $r->session()->get('mfa_new');
        if (! $secret || ! Totp::verify($secret, (string) $r->input('code'))) {
            return back()->withErrors(['code' => 'Kode tidak cocok. Pindai ulang kode QR lalu coba lagi.']);
        }
        $u->forceFill(['mfa_secret' => $secret, 'mfa_enabled_at' => now()])->save();
        $r->session()->forget('mfa_new');
        $r->session()->put('mfa_ok', true);
        AuditLog::record('mfa_diaktifkan', $u, null, null, $u);
        return $this->finish($r, $u);
    }

    public function logout(Request $r)
    {
        if ($u = Auth::user()) {
            UserSession::where('user_id', $u->id)->where('session_ref', hash('sha256', $r->session()->getId()))->whereNull('ended_at')->update(['ended_at' => now()]);
            AuditLog::record('keluar', $u, null, null, $u);
        }
        Auth::logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();
        return redirect('/masuk')->with('status', 'Anda sudah keluar.');
    }
}
