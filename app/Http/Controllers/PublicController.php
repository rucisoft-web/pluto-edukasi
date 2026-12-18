<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Certificate;
use App\Models\IdentityConflict;
use App\Models\Region;
use App\Models\RegistrationOtp;
use App\Models\School;
use App\Models\SchoolRequest;
use App\Models\TeacherProfile;
use App\Models\User;
use App\Models\Workshop;
use App\Models\WorkshopParticipant;
use App\Services\Attendance;
use App\Services\MasterData;
use App\Services\Notifier;
use App\Services\Workshops;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Halaman publik: registrasi workshop (REG-UC01), verifikasi sertifikat (ATT-07), check-in QR (ATT-01). */
class PublicController extends Controller
{
    private function openWorkshop(string $token): Workshop
    {
        $w = Workshop::with('program', 'organizer')->where('registration_token', $token)->firstOrFail();
        return $w;
    }

    private function isOpen(Workshop $w): bool
    {
        return $w->status === 'registrasi' && (! $w->registration_closes_at || $w->registration_closes_at->isFuture());
    }

    public function registration(string $token)
    {
        $w = $this->openWorkshop($token);
        $seated = WorkshopParticipant::where('workshop_id', $w->id)->whereIn('status', Workshops::SEATED)->count();
        $kecamatan = Region::whereIn('id', Region::descendantIds([$w->program->region_id]))->where('type', 'kecamatan')->orderBy('name')->get(['id', 'name']);
        return view('public.register', ['w' => $w, 'open' => $this->isOpen($w), 'full' => $seated >= $w->capacity, 'left' => max(0, $w->capacity - $seated), 'kecamatan' => $kecamatan,
            'levels' => array_intersect_key(MasterData::LEVELS, array_flip($w->program->levels ?? []))]);
    }

    public function searchSchool(Request $r, string $token)
    {
        $w = $this->openWorkshop($token);
        abort_unless($this->isOpen($w), 409, 'Registrasi tidak dibuka.');
        $q = trim((string) $r->query('q'));
        if (mb_strlen($q) < 3) {
            return ['data' => []];
        }
        $regions = Region::descendantIds([$w->program->region_id]);
        $rows = School::with('region:id,name')->whereIn('region_id', $regions)->whereIn('level', $w->program->levels ?? [])
            ->where(fn ($x) => $x->where('npsn', $q)->orWhere('name', 'like', "%$q%"))->where('status', 'terverifikasi')->limit(10)->get();
        return ['data' => $rows->map(fn ($s) => ['npsn' => $s->npsn, 'name' => $s->name, 'address' => $s->address, 'kecamatan' => $s->region?->name, 'level' => $s->level])];
    }

    public function submit(Request $r, string $token)
    {
        $w = $this->openWorkshop($token);
        if (! $this->isOpen($w)) {
            abort(409, 'Registrasi workshop ini tidak dibuka.');
        }
        $d = $r->validate([
            'name' => 'required|max:150', 'email' => 'required|email|max:150', 'phone' => 'required|max:30', 'npsn' => 'nullable|regex:/^[0-9A-Z]{8}$/',
            'new_school' => 'nullable|array', 'new_school.name' => 'required_without:npsn|nullable|max:200', 'new_school.region_id' => 'required_without:npsn|nullable|integer',
            'new_school.address' => 'required_without:npsn|nullable|max:255', 'new_school.npsn' => 'nullable|max:12', 'new_school.level' => 'nullable|max:20',
            'position' => 'required|max:60', 'grade_subject' => 'required|max:120', 'nip' => 'nullable|max:30', 'nuptk' => 'nullable|max:30',
            'privacy' => 'accepted', 'password' => 'nullable|min:10|max:100',
        ], ['privacy.accepted' => 'Persetujuan pemberitahuan privasi wajib dicentang.']);
        $email = strtolower($d['email']);
        $existing = User::where('email', $email)->first();
        if ($existing && ! $existing->isTeacher()) {
            abort(422, 'Email ini terdaftar sebagai akun non-guru. Gunakan email lain.');
        }
        if (! $existing && empty($d['password'])) {
            abort(422, 'Buat kata sandi (min. 10 karakter) untuk akun baru Anda.');
        }
        if (! empty($d['npsn']) && ! School::where('npsn', $d['npsn'])->exists()) {
            abort(422, 'NPSN tidak ditemukan. Pilih "Sekolah saya belum ada" agar diperiksa petugas.');
        }
        if ($existing && WorkshopParticipant::where('workshop_id', $w->id)->where('user_id', $existing->id)->exists()) {
            abort(409, 'Email ini sudah terdaftar pada workshop ini.');
        }
        if (! empty($d['password'])) {
            $d['password'] = Hash::make($d['password']);
        }
        $code = (string) random_int(100000, 999999);
        RegistrationOtp::where('email', $email)->where('workshop_id', $w->id)->whereNull('used_at')->update(['used_at' => now()]);
        RegistrationOtp::create(['workshop_id' => $w->id, 'email' => $email, 'code_hash' => hash('sha256', $code.'|'.$email), 'payload' => $d, 'expires_at' => now()->addMinutes(15)]);
        try {
            Mail::raw("Kode verifikasi pendaftaran {$w->name}: $code\nBerlaku 15 menit. Abaikan email ini bila Anda tidak mendaftar.", fn ($m) => $m->to($email)->subject('Kode verifikasi Pluto Edukasi'));
        } catch (\Throwable $e) {
            report($e);
        }
        return ['otp_sent' => true, 'existing_account' => (bool) $existing, 'demo_code' => config('hub.demo_login') ? $code : null];
    }

    public function verify(Request $r, string $token)
    {
        $w = $this->openWorkshop($token);
        $d = $r->validate(['email' => 'required|email', 'code' => 'required|digits:6']);
        $email = strtolower($d['email']);
        $otp = RegistrationOtp::where('email', $email)->where('workshop_id', $w->id)->whereNull('used_at')->latest('id')->first();
        if (! $otp || $otp->expires_at->isPast()) {
            abort(422, 'Kode verifikasi kedaluwarsa. Kirim ulang formulir.');
        }
        if ($otp->attempts >= 5) {
            abort(429, 'Terlalu banyak percobaan. Kirim ulang formulir.');
        }
        if (! hash_equals($otp->code_hash, hash('sha256', $d['code'].'|'.$email))) {
            $otp->increment('attempts');
            abort(422, 'Kode verifikasi salah.');
        }
        $otp->forceFill(['used_at' => now()])->save();
        $p = $otp->payload;

        [$user, $school, $conflict] = DB::transaction(function () use ($p, $email) {
            $user = User::where('email', $email)->lockForUpdate()->first();
            $conflict = false;
            if (! $user) {
                $user = User::create(['name' => $p['name'], 'email' => $email, 'password' => 'x', 'kind' => 'guru', 'role' => 'guru', 'status' => 'aktif', 'phone' => $p['phone'], 'email_verified_at' => now()]);
                $user->forceFill(['password' => $p['password']])->saveQuietly(); // sudah di-hash
                AuditLog::record('akun_guru_dibuat', $user, null, ['email' => $email, 'via' => 'registrasi'], $user);
            } else {
                $user->forceFill(['email_verified_at' => $user->email_verified_at ?? now()])->save(); // ARC-01: ditautkan lewat verifikasi, bukan dibuat ulang
                AuditLog::record('akun_guru_ditautkan', $user, null, ['via' => 'registrasi OTP'], $user);
            }
            $profile = TeacherProfile::firstOrNew(['user_id' => $user->id]);
            $profile->fill(['position' => $p['position'], 'subject' => $p['grade_subject'], 'privacy_accepted_at' => now()]);
            foreach (['nip', 'nuptk'] as $f) {
                if (! empty($p[$f])) {
                    $other = TeacherProfile::where($f, $p[$f])->where('user_id', '!=', $user->id)->first();
                    if ($other) {
                        IdentityConflict::create(['user_id' => $user->id, 'candidate_user_id' => $other->user_id, 'reason' => strtoupper($f).' sama dengan akun lain', 'payload' => ['field' => $f]]);
                        $conflict = true;
                    } else {
                        $profile->{$f} = $p[$f];
                    }
                }
            }
            $profile->save();
            // REG-02: nomor telepon bersama bukan dasar penggabungan otomatis (hanya dicatat untuk diperiksa)
            $school = ! empty($p['npsn']) ? School::where('npsn', $p['npsn'])->first() : null;
            if (! $school && ! empty($p['new_school'])) {
                SchoolRequest::create(['npsn' => $p['new_school']['npsn'] ?? null, 'name' => $p['new_school']['name'], 'level' => $p['new_school']['level'] ?? null, 'region_id' => $p['new_school']['region_id'] ?? null,
                    'address' => $p['new_school']['address'] ?? null, 'requested_by' => $user->id]);
            }
            if ($school && ! $user->currentSchoolId()) {
                app(MasterData::class)->placeTeacher($user, $school, now()->toDateString(), $user, 'registrasi workshop');
            }
            return [$user, $school, $conflict];
        });

        try {
            $part = app(Workshops::class)->register($w, $user, $school, ['position' => $p['position'], 'grade_subject' => $p['grade_subject']], 'registrasi', $user);
        } catch (HttpException $e) {
            Auth::login($user);
            $r->session()->regenerate();
            return response()->json(['code' => 'CONFLICT', 'message' => $e->getMessage(), 'redirect' => '/app'], $e->getStatusCode());
        }
        Auth::login($user);
        $r->session()->regenerate();
        if ($part->status === 'pending') {
            Notifier::send($user, 'Pendaftaran diterima, menunggu verifikasi', 'Petugas memeriksa data sekolah/identitas Anda sebelum konfirmasi kuota '.$w->code.'.', '/app');
        }
        return ['status' => $part->status, 'label' => Workshops::P_STATUSES[$part->status], 'waitlist_no' => $part->waitlist_no, 'conflict' => $conflict, 'redirect' => '/app'];
    }

    // ---------------------------------------------------------------- Verifikasi sertifikat (ATT-07)
    public function verifyForm(Request $r)
    {
        if ($r->filled('serial')) {
            $c = Certificate::where('serial', trim($r->query('serial')))->first();
            return $c ? redirect('/verifikasi/'.$c->verify_code) : view('public.verify', ['c' => null, 'notFound' => true]);
        }
        return view('public.verify', ['c' => null, 'notFound' => false]);
    }

    public function verifyCertificate(string $code)
    {
        $c = Certificate::where('verify_code', $code)->first();
        return view('public.verify', ['c' => $c, 'notFound' => ! $c]);
    }

    // ---------------------------------------------------------------- Check-in QR
    public function checkinPage(Request $r)
    {
        return view('public.checkin', ['token' => (string) $r->query('t'), 'result' => null, 'error' => null]);
    }

    public function checkin(Request $r)
    {
        $token = (string) $r->input('t');
        try {
            $res = app(Attendance::class)->checkIn($token, $r->user());
            return view('public.checkin', ['token' => $token, 'result' => $res, 'error' => null]);
        } catch (HttpException $e) {
            return view('public.checkin', ['token' => $token, 'result' => null, 'error' => $e->getMessage()]);
        }
    }
}
