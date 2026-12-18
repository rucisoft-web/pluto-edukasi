<?php

namespace App\Services;

use App\Models\Assessment;
use App\Models\AuditLog;
use App\Models\Certificate;
use App\Models\PracticeTask;
use App\Models\User;
use App\Models\Workshop;
use App\Models\WorkshopAttendance;
use App\Models\WorkshopParticipant;
use App\Models\WorkshopSession;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Bab 6: QR kehadiran bertanda tangan, asesmen, tugas praktik, sertifikat. */
class Attendance
{
    private static function key(): string
    {
        return hash('sha256', 'hub-attendance|'.config('app.key'), true);
    }

    private static function b64(string $s): string { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }

    /** ATT-01: token berisi session ID, masa berlaku, nonce; ditandatangani HMAC. */
    public static function token(WorkshopSession $s, ?int $minutes = null): array
    {
        $exp = now()->addMinutes($minutes ?? config('hub.attendance_qr_minutes'))->timestamp;
        $payload = self::b64(json_encode(['s' => $s->id, 'e' => $exp, 'n' => Str::random(6)]));
        $sig = self::b64(substr(hash_hmac('sha256', $payload, self::key(), true), 0, 18));
        return ['token' => $payload.'.'.$sig, 'expires_at' => date(DATE_ATOM, $exp)];
    }

    public static function parse(string $token): WorkshopSession
    {
        $parts = explode('.', $token);
        if (count($parts) !== 2) {
            throw new HttpException(422, 'QR kehadiran tidak valid.');
        }
        [$payload, $sig] = $parts;
        $expect = self::b64(substr(hash_hmac('sha256', $payload, self::key(), true), 0, 18));
        if (! hash_equals($expect, $sig)) {
            throw new HttpException(422, 'Tanda tangan QR kehadiran tidak valid.');
        }
        $d = json_decode(base64_decode(strtr($payload, '-_', '+/')), true);
        if (! is_array($d) || empty($d['s']) || empty($d['e'])) {
            throw new HttpException(422, 'QR kehadiran tidak valid.');
        }
        if ($d['e'] < time()) {
            throw new HttpException(410, 'QR kehadiran sudah kedaluwarsa. Minta panitia menampilkan QR baru.');
        }
        return WorkshopSession::findOrFail($d['s']);
    }

    /** Check-in idempoten: scan ulang tidak menggandakan kehadiran. */
    public function checkIn(string $token, User $user): array
    {
        $s = self::parse($token);
        $p = WorkshopParticipant::where('workshop_id', $s->workshop_id)->where('user_id', $user->id)->first();
        if (! $p || ! in_array($p->status, Workshops::SEATED, true)) {
            throw new HttpException(403, 'Hanya peserta terkonfirmasi angkatan ini yang dapat check-in.');
        }
        if ($s->workshop->status !== 'berlangsung') {
            throw new HttpException(409, 'Workshop belum/tidak sedang berlangsung.');
        }
        $existing = WorkshopAttendance::where('participant_id', $p->id)->where('session_id', $s->id)->first();
        if ($existing) {
            return ['status' => 'sudah_tercatat', 'checked_at' => $existing->checked_at->toIso8601String(), 'session' => $s->title];
        }
        try {
            $a = WorkshopAttendance::create(['participant_id' => $p->id, 'session_id' => $s->id, 'checked_at' => now(), 'status' => 'hadir', 'method' => 'qr']);
        } catch (\Illuminate\Database\QueryException) {
            $a = WorkshopAttendance::where('participant_id', $p->id)->where('session_id', $s->id)->firstOrFail();
            return ['status' => 'sudah_tercatat', 'checked_at' => $a->checked_at->toIso8601String(), 'session' => $s->title];
        }
        return ['status' => 'tercatat', 'checked_at' => $a->checked_at->toIso8601String(), 'session' => $s->title];
    }

    /** ATT-02: koreksi manual oleh petugas dengan alasan. */
    public function correct(WorkshopParticipant $p, WorkshopSession $s, string $status, string $reason, User $actor): WorkshopAttendance
    {
        if (mb_strlen(trim($reason)) < 5) {
            abort(422, 'Alasan koreksi wajib (min. 5 karakter).');
        }
        if ($s->workshop_id !== $p->workshop_id) {
            abort(422, 'Sesi bukan bagian dari workshop peserta.');
        }
        return DB::transaction(function () use ($p, $s, $status, $reason, $actor) {
            $a = WorkshopAttendance::where('participant_id', $p->id)->where('session_id', $s->id)->lockForUpdate()->first();
            $before = $a?->only(['status', 'method', 'checked_at']);
            $a = $a ?: new WorkshopAttendance(['participant_id' => $p->id, 'session_id' => $s->id, 'checked_at' => $s->starts_at]);
            $a->fill(['status' => $status, 'method' => 'manual', 'corrected_by' => $actor->id, 'reason' => $reason])->save();
            AuditLog::record('koreksi_kehadiran', $a, $before, ['status' => $status, 'alasan' => $reason], $actor);
            return $a;
        });
    }

    public static function policy(Workshop $w): array
    {
        return array_replace(Settings::get('pass_policy'), (array) ($w->program?->pass_policy ?? []), (array) ($w->pass_policy ?? []));
    }

    /** ATT-06: evaluasi syarat kelulusan per peserta. */
    public function evaluate(WorkshopParticipant $p): array
    {
        $w = $p->workshop;
        $pol = self::policy($w);
        $totalJp = (int) $w->sessions()->sum('jp');
        $attJp = (int) WorkshopSession::whereIn('id', WorkshopAttendance::where('participant_id', $p->id)->where('status', 'hadir')->select('session_id'))->sum('jp');
        $attPct = $totalJp ? round($attJp / $totalJp * 100, 1) : 0;
        $post = Assessment::where('participant_id', $p->id)->where('type', 'post')->orderByDesc('score')->first();
        $pre = Assessment::where('participant_id', $p->id)->where('type', 'pre')->orderBy('attempt')->first();
        $mt = Assessment::where('participant_id', $p->id)->where('type', 'microteaching')->orderByDesc('score')->first();
        $tasks = PracticeTask::where('participant_id', $p->id)->where('status', 'lulus')->whereNotNull('content_uuid')->distinct()->count('content_uuid');
        $checks = [
            ['key' => 'kehadiran', 'label' => "Kehadiran ≥ {$pol['attendance_pct']}% JP", 'value' => "$attPct% ($attJp/$totalJp JP)", 'ok' => $totalJp > 0 && $attPct >= $pol['attendance_pct']],
            ['key' => 'post', 'label' => "Post-test ≥ {$pol['post_min']}", 'value' => $post ? (string) $post->score : 'belum', 'ok' => $post && $post->score >= $pol['post_min']],
            ['key' => 'materi', 'label' => "{$pol['min_tasks']} materi berbeda lulus", 'value' => (string) $tasks, 'ok' => $tasks >= $pol['min_tasks']],
        ];
        if ($pol['microteaching']) {
            $checks[] = ['key' => 'microteaching', 'label' => 'Microteaching lulus (≥ '.$pol['microteaching_min'].')', 'value' => $mt ? (string) $mt->score : 'belum', 'ok' => $mt && $mt->score >= $pol['microteaching_min']];
        }
        $eligible = ! in_array(false, array_column($checks, 'ok'), true);
        return ['eligible' => $eligible, 'checks' => $checks, 'pre' => $pre?->score, 'post' => $post?->score,
            'gain' => ($pre && $post && $pre->form_version === $post->form_version) ? round($post->score - $pre->score, 1) : null, 'policy' => $pol];
    }

    public function issue(WorkshopParticipant $p, User $actor): Certificate
    {
        return DB::transaction(function () use ($p, $actor) {
            $p = WorkshopParticipant::lockForUpdate()->findOrFail($p->id);
            if ($c = Certificate::where('participant_id', $p->id)->first()) {
                if ($c->revoked_at) {
                    abort(422, 'Sertifikat peserta ini telah dicabut. Penerbitan ulang memerlukan peninjauan admin.');
                }
                return $c;
            }
            if (! in_array($p->workshop->status, ['selesai', 'dievaluasi', 'berlangsung'], true)) {
                abort(422, 'Sertifikat hanya diterbitkan untuk workshop yang berlangsung/selesai.');
            }
            $ev = $this->evaluate($p);
            if (! $ev['eligible']) {
                $fail = collect($ev['checks'])->where('ok', false)->pluck('label')->implode(', ');
                abort(422, 'Syarat sertifikat belum terpenuhi: '.$fail.'.');
            }
            $w = $p->workshop;
            $seq = Certificate::whereHas('participant', fn ($q) => $q->where('workshop_id', $w->id))->count() + 1;
            $serial = 'PE/'.$w->code.'/'.str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
            while (Certificate::where('serial', $serial)->exists()) {
                $serial .= '-'.Str::upper(Str::random(2));
            }
            $c = Certificate::create([
                'participant_id' => $p->id, 'serial' => $serial, 'verify_code' => Str::lower(Str::random(16)), 'issued_at' => now(), 'issued_by' => $actor->id,
                'snapshot' => ['name' => $p->user->name, 'school' => $p->school?->name, 'workshop' => $w->name, 'code' => $w->code, 'jp' => $w->jp,
                    'start' => $w->start_at->timezone($w->timezone)->toDateString(), 'end' => $w->end_at->timezone($w->timezone)->toDateString(), 'program' => $w->program->name],
            ]);
            $p->forceFill(['status' => 'completed', 'completed_at' => now()])->save();
            AuditLog::record('sertifikat_terbit', $c, null, ['serial' => $serial], $actor);
            Notifier::send($p->user, 'Sertifikat workshop terbit', "Sertifikat $serial untuk {$w->name} sudah dapat diunduh di Portal Guru.", '/app');
            return $c;
        });
    }

    public function revoke(Certificate $c, string $reason, User $actor): Certificate
    {
        if (mb_strlen(trim($reason)) < 5) {
            abort(422, 'Alasan pencabutan wajib.');
        }
        $c->forceFill(['revoked_at' => now(), 'revoked_reason' => $reason])->save();
        AuditLog::record('sertifikat_dicabut', $c, null, ['alasan' => $reason], $actor);
        return $c;
    }
}
