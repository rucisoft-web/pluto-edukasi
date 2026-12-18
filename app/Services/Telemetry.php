<?php

namespace App\Services;

use App\Models\ActivityEvent;
use App\Models\Alert;
use App\Models\ContentVersion;
use App\Models\DeadLetter;
use App\Models\LearningContent;
use App\Models\PlayerDevice;
use App\Models\SchoolDailyStatistic;
use App\Models\SyncLog;
use App\Models\User;
use App\Models\UserDailyStatistic;
use App\Models\WorkshopParticipant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Bab 10 & 11: penerimaan event, deduplikasi, sinkronisasi Player offline, metadata materi, agregasi harian.
 */
class Telemetry
{
    public const TYPES = [
        'LOGIN_SUCCESS', 'CONTENT_CREATED', 'CONTENT_UPDATED', 'CONTENT_VALIDATED', 'CONTENT_PUBLISHED', 'CONTENT_ARCHIVED',
        'PLAYER_SESSION_STARTED', 'PLAYER_SESSION_COMPLETED', 'CLASS_CREATED', 'ASSESSMENT_CREATED', 'MARKETPLACE_SUBMITTED', 'MARKETPLACE_STATUS',
    ];
    public const MEANINGFUL = ['CONTENT_CREATED', 'CONTENT_UPDATED', 'CONTENT_VALIDATED', 'CONTENT_PUBLISHED', 'PLAYER_SESSION_STARTED', 'PLAYER_SESSION_COMPLETED', 'CLASS_CREATED', 'ASSESSMENT_CREATED', 'MARKETPLACE_SUBMITTED'];
    public const SOURCES = ['STUDIO', 'PLAYER', 'KELAS', 'MARKETPLACE', 'HUB'];
    /** ACT-01: LOGIN_SUCCESS hanya dari server autentikasi (token layanan modul atau Pluto Edukasi), bukan klaim browser/perangkat. */
    public const AUTH_SOURCES = ['STUDIO', 'KELAS', 'MARKETPLACE', 'HUB'];

    private array $touchedUsers = [];
    private array $touchedSchools = [];
    private array $lateUsers = [];

    public static function tz(): string
    {
        return config('app.program_timezone', 'Asia/Jakarta');
    }

    /**
     * @param  array  $ctx  ['kind' => service|user|device, 'source' => STUDIO..., 'user' => ?User, 'device' => ?PlayerDevice]
     * @return array hasil per event_id: accepted|duplicate|rejected (+reason)
     */
    public function ingest(array $events, array $ctx): array
    {
        if (count($events) > config('hub.events_max_batch')) {
            abort(422, 'Maksimal '.config('hub.events_max_batch').' event per batch.');
        }
        $this->touchedUsers = $this->touchedSchools = $this->lateUsers = [];
        $results = [];
        foreach ($events as $i => $e) {
            $id = is_array($e) ? (string) ($e['event_id'] ?? '') : '';
            try {
                [$status, $reason] = $this->one(is_array($e) ? $e : [], $ctx);
            } catch (\Throwable $ex) {
                DeadLetter::create(['source' => $ctx['source'] ?? 'API', 'reference' => $id ?: ('index '.$i), 'payload' => is_array($e) ? $e : ['raw' => $e], 'error' => mb_substr($ex->getMessage(), 0, 1000)]);
                [$status, $reason] = ['rejected', 'gagal diproses; masuk dead-letter queue'];
            }
            $results[] = ['event_id' => $id ?: null, 'status' => $status] + ($reason ? ['reason' => $reason] : []);
        }
        $this->flushAggregates();
        return $results;
    }

    private function one(array $e, array $ctx): array
    {
        $id = (string) ($e['event_id'] ?? '');
        if (! Str::isUuid($id)) {
            return ['rejected', 'event_id harus UUID'];
        }
        if ((int) ($e['schema_version'] ?? 0) !== 1) {
            return ['rejected', 'schema_version tidak didukung'];
        }
        $type = strtoupper((string) ($e['event_type'] ?? $e['type'] ?? ''));
        if (! in_array($type, self::TYPES, true)) {
            return ['rejected', 'event_type tidak dikenal'];
        }
        $source = $ctx['source'] ?? strtoupper((string) ($e['source'] ?? ''));
        if (! in_array($source, self::SOURCES, true)) {
            return ['rejected', 'source tidak dikenal'];
        }
        if ($type === 'LOGIN_SUCCESS' && ($ctx['kind'] !== 'service' || ! in_array($source, self::AUTH_SOURCES, true))) {
            return ['rejected', 'LOGIN_SUCCESS hanya diterima dari server autentikasi'];
        }
        if (ActivityEvent::where('event_id', $id)->exists()) {
            return ['duplicate', null];
        }
        try {
            $occ = Carbon::parse((string) ($e['occurred_at'] ?? ''))->setTimezone(config('app.timezone'));
        } catch (\Throwable) {
            return ['rejected', 'occurred_at tidak valid'];
        }
        $now = now()->setTimezone(config('app.timezone'));
        $skew = $occ->gt($now->copy()->addMinutes(config('hub.clock_skew_minutes')));
        if ($occ->gt($now->copy()->addDay())) {
            return ['rejected', 'occurred_at terlalu jauh di masa depan (jam perangkat salah)'];
        }
        if ($occ->lt($now->copy()->subDays(400))) {
            return ['rejected', 'occurred_at di luar jendela retensi'];
        }
        $late = $occ->lt($now->copy()->subHours(config('hub.late_event_hours')));

        // Identitas aktor diturunkan dari token/server (bukan user_id klien).
        $user = null;
        if ($ctx['kind'] === 'user') {
            $user = $ctx['user'];
        } elseif ($ctx['kind'] === 'service' && ! empty($e['actor_uuid'])) {
            $user = User::where('uuid', $e['actor_uuid'])->first();
            if (! $user) {
                return ['rejected', 'actor_uuid tidak dikenal'];
            }
        } elseif ($ctx['kind'] === 'device' && ! empty($e['actor_token'])) {
            $claims = Memberships::verifyToken((string) $e['actor_token']);
            $user = $claims ? User::where('uuid', $claims['sub'])->first() : null; // token tidak sah → sesi tanpa identitas guru
        }
        $device = $ctx['device'] ?? null;
        if (! $device && ! empty($e['device_id']) && $ctx['kind'] === 'service') {
            $device = PlayerDevice::where('device_code', $e['device_id'])->first();
        }
        $schoolId = $user?->schoolAt($occ)?->id ?? $device?->school_id;
        $localDate = $occ->copy()->timezone(self::tz())->toDateString();
        $content = isset($e['content_id']) ? mb_substr((string) $e['content_id'], 0, 64) : null;
        $meta = (array) ($e['metadata'] ?? []);

        if ($type === 'CONTENT_VALIDATED' && in_array(strtolower((string) ($meta['validator_role'] ?? '')), ['ai', 'sistem', 'system'], true)) {
            return ['rejected', 'validasi materi harus oleh guru/kurator, bukan AI (CNT-03)'];
        }

        try {
            DB::transaction(function () use ($id, $user, $schoolId, $device, $content, $type, $source, $occ, $now, $localDate, $late, $skew, $meta, $e) {
                ActivityEvent::create([
                    'event_id' => $id, 'user_id' => $user?->id, 'school_id' => $schoolId, 'device_id' => $device?->id, 'content_uuid' => $content,
                    'type' => $type, 'source' => $source, 'occurred_at' => $occ, 'received_at' => $now, 'local_date' => $localDate,
                    'schema_version' => 1, 'meaningful' => in_array($type, self::MEANINGFUL, true) && ($user !== null || str_starts_with($type, 'PLAYER_')),
                    'late' => $late, 'clock_skew' => $skew, 'metadata' => $meta ?: null,
                ]);
                if ($content && str_starts_with($type, 'CONTENT_') || $type === 'MARKETPLACE_SUBMITTED' || $type === 'MARKETPLACE_STATUS') {
                    $this->applyContent($type, $source, $content, $user, $schoolId, $occ, $meta, $e);
                }
            });
        } catch (\Illuminate\Database\QueryException $ex) {
            if (ActivityEvent::where('event_id', $id)->exists()) {
                return ['duplicate', null];
            }
            throw $ex;
        }
        if ($user) {
            $this->touchedUsers[$user->id.'|'.$localDate] = [$user->id, $localDate, $schoolId];
            if ($late) {
                $this->lateUsers[$user->id] = true;
            }
        }
        if ($schoolId) {
            $this->touchedSchools[$schoolId.'|'.$localDate] = [$schoolId, $localDate];
        }
        return ['accepted', $late ? 'diterima terlambat; statistik hari terkait dihitung ulang' : ($skew ? 'jam perangkat menyimpang' : null)];
    }

    /** CNT-01/02/03/07: satu materi dihitung satu kali per content ID; revisi masuk versi. Event server Studio sumber utama pembuatan materi. */
    private function applyContent(string $type, string $source, ?string $uuid, ?User $user, ?int $schoolId, Carbon $occ, array $m, array $e): void
    {
        if (! $uuid) {
            return;
        }
        $c = LearningContent::where('uuid', $uuid)->lockForUpdate()->first();
        if (! $c) {
            if ($type !== 'CONTENT_CREATED' || $source !== 'STUDIO') {
                if (! in_array($type, ['CONTENT_UPDATED', 'CONTENT_VALIDATED', 'CONTENT_PUBLISHED'], true) || $source !== 'STUDIO') {
                    return;
                }
            }
            $c = LearningContent::create([
                'uuid' => $uuid, 'creator_id' => $user?->id, 'school_id' => $schoolId, 'title' => mb_substr((string) ($m['title'] ?? 'Tanpa judul'), 0, 250),
                'level' => $m['level'] ?? null, 'phase' => $m['phase'] ?? null, 'grade' => $m['grade'] ?? null, 'subject' => $m['subject'] ?? null,
                'type' => $m['content_type'] ?? null, 'objectives' => $m['objectives'] ?? null, 'status' => 'draft', 'source_created_at' => $occ,
                'excluded' => (bool) ($m['is_template'] ?? false) || (bool) ($m['is_test'] ?? false), 'excluded_reason' => ! empty($m['is_template']) ? 'template uji' : (! empty($m['is_test']) ? 'materi uji' : null),
                'workshop_id' => $user ? $this->attributeWorkshop($user->id, $occ) : null,
            ]);
            ContentVersion::firstOrCreate(['content_id' => $c->id, 'version' => 1], ['created_at' => $occ]);
            if (! empty($m['duplicate_of'])) {
                $c->forceFill(['excluded' => true, 'excluded_reason' => 'duplikasi dari '.$m['duplicate_of']])->save();
            }
        }
        switch ($type) {
            case 'CONTENT_UPDATED':
                $v = (int) ($m['version'] ?? ($c->version_count + 1));
                if (! ContentVersion::where('content_id', $c->id)->where('version', $v)->exists()) {
                    ContentVersion::create(['content_id' => $c->id, 'version' => $v, 'created_at' => $occ]);
                }
                $c->forceFill(['version_count' => ContentVersion::where('content_id', $c->id)->count()] + array_filter(['title' => $m['title'] ?? null, 'subject' => $m['subject'] ?? null]))->save();
                break;
            case 'CONTENT_VALIDATED':
                $c->forceFill(['status' => $c->status === 'published' ? 'published' : 'validated', 'validated_at' => $occ, 'validated_by_name' => $m['validator_name'] ?? $user?->name, 'validator_role' => $m['validator_role'] ?? 'guru'])->save();
                ContentVersion::where('content_id', $c->id)->orderByDesc('version')->limit(1)->update(['validated_at' => $occ]);
                break;
            case 'CONTENT_PUBLISHED':
                $c->forceFill(['status' => 'published', 'published_at' => $occ])->save();
                break;
            case 'CONTENT_ARCHIVED':
                $c->forceFill(['status' => 'archived'])->save();
                break;
            case 'MARKETPLACE_SUBMITTED':
            case 'MARKETPLACE_STATUS':
                $c->forceFill(['marketplace_status' => $m['status'] ?? 'diajukan'])->save();
                break;
        }
    }

    /** Atribusi eksplisit: materi dibuat dalam 180 hari setelah mulai workshop yang diikuti (terkonfirmasi/hadir/lulus). */
    private function attributeWorkshop(int $userId, Carbon $at): ?int
    {
        return WorkshopParticipant::where('workshop_participants.user_id', $userId)->whereIn('workshop_participants.status', Workshops::SEATED)
            ->join('workshops', 'workshops.id', '=', 'workshop_participants.workshop_id')
            ->where('workshops.start_at', '<=', $at)->where('workshops.start_at', '>=', $at->copy()->subDays(180))
            ->orderByDesc('workshops.start_at')->value('workshops.id');
    }

    private function flushAggregates(): void
    {
        foreach ($this->touchedUsers as [$uid, $date]) {
            self::recomputeUserDay($uid, $date);
        }
        foreach ($this->touchedSchools as [$sid, $date]) {
            self::recomputeSchoolDay($sid, $date);
        }
        if ($this->lateUsers) {
            // CRM: event offline terlambat → alert terkait ditandai perlu evaluasi ulang
            Alert::where('object_type', 'user')->whereIn('object_id', array_keys($this->lateUsers))
                ->whereIn('status', ['baru', 'divalidasi', 'ditugaskan'])->update(['status' => 'perlu_evaluasi', 'updated_at' => now()]);
        }
    }

    public static function recomputeUserDay(int $userId, string $date): void
    {
        $q = ActivityEvent::where('user_id', $userId)->where('local_date', $date);
        $row = [
            'school_id' => (clone $q)->whereNotNull('school_id')->orderByDesc('occurred_at')->value('school_id'),
            'login_count' => (clone $q)->where('type', 'LOGIN_SUCCESS')->count(),
            'meaningful_count' => (clone $q)->where('meaningful', true)->count(),
            'new_contents' => LearningContent::where('creator_id', $userId)->where('excluded', false)
                ->whereBetween('source_created_at', self::dayRange($date))->count(),
            'playback_count' => (clone $q)->where('type', 'PLAYER_SESSION_COMPLETED')->count(),
        ];
        UserDailyStatistic::updateOrCreate(['user_id' => $userId, 'local_date' => $date], $row);
    }

    public static function dayRange(string $date): array
    {
        $s = Carbon::parse($date, self::tz())->startOfDay();
        return [$s->copy()->setTimezone(config('app.timezone')), $s->copy()->endOfDay()->setTimezone(config('app.timezone'))];
    }

    public static function recomputeSchoolDay(int $schoolId, string $date): void
    {
        $eligible = DB::table('membership_seats')->join('memberships', 'memberships.id', '=', 'membership_seats.membership_id')
            ->join('teacher_school_histories as h', 'h.user_id', '=', 'membership_seats.user_id')
            ->whereIn('memberships.status', ['active', 'trial', 'expired'])
            ->where('membership_seats.valid_from', '<=', $date)->where('membership_seats.valid_to', '>=', $date)
            ->where('h.school_id', $schoolId)->where('h.valid_from', '<=', $date)->where(fn ($q) => $q->whereNull('h.valid_to')->orWhere('h.valid_to', '>=', $date))
            ->distinct()->count('membership_seats.user_id');
        $ev = ActivityEvent::where('school_id', $schoolId)->where('local_date', $date);
        SchoolDailyStatistic::updateOrCreate(['school_id' => $schoolId, 'local_date' => $date], [
            'eligible_users' => $eligible,
            'active_users' => (clone $ev)->where('meaningful', true)->whereNotNull('user_id')->distinct()->count('user_id'),
            'contents' => LearningContent::where('school_id', $schoolId)->where('excluded', false)->whereBetween('source_created_at', self::dayRange($date))->count(),
            'ifp_sessions' => (clone $ev)->where('type', 'PLAYER_SESSION_COMPLETED')->whereIn('device_id', PlayerDevice::select('id')->where('verified_ifp', true))->count(),
            'device_sessions' => (clone $ev)->where('type', 'PLAYER_SESSION_COMPLETED')->count(),
        ]);
    }

    /** ACT-05: sinkronisasi batch Player dengan ack per event; batch_id yang sama dikembalikan hasil sebelumnya. */
    public function playerSync(PlayerDevice $d, string $batchId, array $events): array
    {
        if ($log = SyncLog::where('batch_id', $batchId)->first()) {
            if ($log->device_id !== $d->id) {
                abort(409, 'batch_id sudah dipakai perangkat lain.');
            }
            $acks = array_map(fn ($r) => ['event_id' => $r['event_id'], 'status' => $r['status'] === 'accepted' ? 'duplicate' : $r['status']] + (isset($r['reason']) ? ['reason' => $r['reason']] : []), $log->result ?? []);
            return ['batch_id' => $batchId, 'replayed' => true, 'acks' => $acks];
        }
        $res = $this->ingest($events, ['kind' => 'device', 'source' => 'PLAYER', 'device' => $d]);
        try {
            SyncLog::create(['batch_id' => $batchId, 'device_id' => $d->id, 'source' => 'PLAYER', 'count' => count($events),
                'accepted' => count(array_filter($res, fn ($r) => $r['status'] === 'accepted')), 'duplicate' => count(array_filter($res, fn ($r) => $r['status'] === 'duplicate')),
                'rejected' => count(array_filter($res, fn ($r) => $r['status'] === 'rejected')), 'result' => $res, 'received_at' => now()]);
        } catch (\Illuminate\Database\QueryException) {
            // batch yang sama datang bersamaan: event sudah dideduplikasi per UUID
        }
        $d->forceFill(['last_sync_at' => now()])->save();
        return ['batch_id' => $batchId, 'replayed' => false, 'acks' => $res];
    }

    /** ARC-03: replay aman dan tercatat. */
    public function replay(DeadLetter $dl, User $actor): array
    {
        if ($dl->status !== 'gagal') {
            abort(422, 'Hanya entri berstatus gagal yang dapat diputar ulang.');
        }
        if ($dl->attempts >= config('hub.max_retry') + 1) {
            abort(422, 'Batas percobaan ulang tercapai. Tandai diabaikan atau perbaiki sumbernya.');
        }
        $res = $this->ingest([$dl->payload], ['kind' => 'service', 'source' => in_array($dl->source, self::SOURCES, true) ? $dl->source : 'HUB']);
        $ok = in_array($res[0]['status'] ?? '', ['accepted', 'duplicate'], true);
        $dl->forceFill(['attempts' => $dl->attempts + 1, 'status' => $ok ? 'diputar_ulang' : 'gagal', 'replayed_at' => now(), 'replayed_by' => $actor->id, 'replay_result' => json_encode($res[0])])->save();
        \App\Models\AuditLog::record('replay_dead_letter', $dl, null, $res[0], $actor);
        return $res[0];
    }

    /** Catat LOGIN_SUCCESS dari server autentikasi Pluto Edukasi sendiri (ACT-01). */
    public static function recordLogin(User $u, string $sessionRef): void
    {
        \App\Models\UserSession::create(['user_id' => $u->id, 'session_ref' => hash('sha256', $sessionRef), 'source' => 'HUB', 'started_at' => now(), 'ip' => request()?->ip()]);
        if ($u->isTeacher()) {
            app(self::class)->ingest([['event_id' => (string) Str::uuid(), 'schema_version' => 1, 'event_type' => 'LOGIN_SUCCESS', 'occurred_at' => now()->toIso8601String(), 'actor_uuid' => $u->uuid]], ['kind' => 'service', 'source' => 'HUB']);
        }
    }
}
