<?php

namespace App\Services;

use App\Models\ActivityEvent;
use App\Models\Alert;
use App\Models\AuditLog;
use App\Models\FollowUpTask;
use App\Models\LearningContent;
use App\Models\MembershipSeat;
use App\Models\PlayerDevice;
use App\Models\SupportTicket;
use App\Models\TaskLog;
use App\Models\TicketMessage;
use App\Models\User;
use App\Models\UserDailyStatistic;
use App\Models\WorkshopParticipant;
use App\Support\Perm;
use App\Support\Settings;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Bab 14: aturan alert, deduplikasi per aturan/objek/periode, tugas pendampingan, tiket dukungan. */
class Crm
{
    public const RULES = [
        'belum_aktivasi' => 'Belum aktivasi akun', 'belum_login_7' => 'Belum login 7 hari', 'belum_materi_14' => 'Belum membuat materi 14 hari',
        'tidak_aktif_30' => 'Tidak aktif 30 hari', 'sinkron_terlambat' => 'Sinkronisasi perangkat terlambat', 'akses_berakhir' => 'Hak akses segera berakhir',
    ];
    public const TASK_STATUSES = ['open' => 'Terbuka', 'assigned' => 'Ditugaskan', 'in_progress' => 'Dikerjakan', 'resolved' => 'Terselesaikan', 'closed' => 'Ditutup', 'reopened' => 'Dibuka kembali'];
    public const TASK_FLOW = ['open' => ['assigned', 'closed'], 'assigned' => ['in_progress', 'closed'], 'in_progress' => ['resolved'], 'resolved' => ['closed', 'reopened'], 'closed' => ['reopened'], 'reopened' => ['assigned', 'in_progress']];

    private function period(string $rule, int $cooldownDays): string
    {
        return 'P'.intdiv((int) (now()->timestamp / 86400), max(1, $cooldownDays));
    }

    private function raise(string $rule, string $type, int $id, string $period, array $details, ?int $schoolId, ?int $programId = null): ?Alert
    {
        $key = "$rule|$type|$id|$period";
        if (Alert::where('dedup_key', $key)->exists()) {
            return null;
        }
        try {
            $regionId = $schoolId ? \App\Models\School::whereKey($schoolId)->value('region_id') : null;
            return Alert::create(['rule' => $rule, 'object_type' => $type, 'object_id' => $id, 'period' => $period, 'dedup_key' => $key, 'details' => $details,
                'school_id' => $schoolId, 'region_id' => $regionId, 'program_id' => $programId, 'last_evaluated_at' => now()]);
        } catch (QueryException) {
            return null; // race: sudah dibuat proses lain
        }
    }

    /** Kondisi aturan untuk satu guru (dipakai juga saat evaluasi ulang). */
    private function userCondition(string $rule, int $userId, array $cfg, ?Carbon $workshopEnd): ?array
    {
        $now = now();
        $everLogin = UserDailyStatistic::where('user_id', $userId)->where('login_count', '>', 0)->max('local_date');
        switch ($rule) {
            case 'belum_aktivasi':
                return (! $everLogin && $workshopEnd && $workshopEnd->lte($now->copy()->subDays($cfg['days']))) ? ['hari_sejak_workshop' => (int) $workshopEnd->diffInDays($now)] : null;
            case 'belum_login_7':
                return ($everLogin && Carbon::parse($everLogin)->lt($now->copy()->subDays($cfg['days']))) ? ['login_terakhir' => $everLogin] : null;
            case 'belum_materi_14':
                $has = LearningContent::where('creator_id', $userId)->where('excluded', false)->exists();
                return (! $has && $workshopEnd && $workshopEnd->lte($now->copy()->subDays($cfg['days']))) ? ['materi' => 0] : null;
            case 'tidak_aktif_30':
                $c = Analytics::classify([$userId])[$userId] ?? null;
                return ($c && in_array($c['class'], ['tidak_aktif', 'dormant'], true)) ? ['kelas' => $c['class'], 'aktif_terakhir' => $c['last_active']] : null;
        }
        return null;
    }

    /** Scheduler: hitung kondisi → alert (tanpa duplikasi), eskalasi, evaluasi ulang. */
    public function evaluate(): array
    {
        $rules = Settings::get('alert_rules');
        $made = 0;
        $parts = WorkshopParticipant::with('workshop:id,end_at,program_id')->whereIn('status', Workshops::SEATED)
            ->whereHas('workshop', fn ($q) => $q->whereIn('status', ['selesai', 'dievaluasi', 'berlangsung']))->get()->unique('user_id');
        foreach (['belum_aktivasi', 'belum_login_7', 'belum_materi_14', 'tidak_aktif_30'] as $rule) {
            $cfg = $rules[$rule];
            if (empty($cfg['on'])) {
                continue;
            }
            $period = $this->period($rule, $cfg['cooldown_days']);
            foreach ($parts as $p) {
                $cond = $this->userCondition($rule, $p->user_id, $cfg, $p->workshop?->end_at);
                if ($cond && $this->raise($rule, 'user', $p->user_id, $period, $cond, $p->school_id, $p->workshop?->program_id)) {
                    $made++;
                }
            }
        }
        if (! empty($rules['sinkron_terlambat']['on'])) {
            $period = $this->period('sinkron_terlambat', $rules['sinkron_terlambat']['cooldown_days']);
            foreach (PlayerDevice::where('status', 'aktif')->whereNotNull('last_sync_at')->where('last_sync_at', '<', now()->subHours($rules['sinkron_terlambat']['hours']))->get() as $d) {
                if ($this->raise('sinkron_terlambat', 'device', $d->id, $period, ['perangkat' => $d->label ?? $d->device_code, 'sinkron_terakhir' => $d->last_sync_at?->toIso8601String()], $d->school_id)) {
                    $made++;
                }
            }
        }
        if (! empty($rules['akses_berakhir']['on'])) {
            $today = now()->startOfDay();
            foreach (MembershipSeat::with('membership')->whereBetween('valid_to', [$today->toDateString(), $today->copy()->addDays(30)->toDateString()])
                ->whereHas('membership', fn ($q) => $q->whereIn('status', ['active', 'trial']))->get() as $s) {
                if (\App\Models\Membership::where('renewed_from_id', $s->membership_id)->whereIn('status', ['active', 'pending'])->exists()) {
                    continue;
                }
                $left = (int) $today->diffInDays($s->valid_to);
                $bucket = collect($rules['akses_berakhir']['days'])->sort()->first(fn ($d) => $left <= $d);
                if ($bucket !== null && $this->raise('akses_berakhir', 'user', $s->user_id, 'H-'.$bucket.':'.$s->valid_to->toDateString(), ['sisa_hari' => $left, 'berakhir' => $s->valid_to->toDateString(), 'kontrak' => $s->membership->number], app(\App\Models\User::class)->find($s->user_id)?->currentSchoolId())) {
                    $made++;
                }
            }
        }
        // Eskalasi alert yang belum divalidasi
        $esc = Alert::where('status', 'baru')->where('level', 1)->where('created_at', '<', now()->subDays($rules['escalate_after_days']))->update(['level' => 2, 'updated_at' => now()]);
        // Evaluasi ulang alert yang ditandai karena data terlambat
        $re = 0;
        foreach (Alert::where('status', 'perlu_evaluasi')->get() as $a) {
            $still = $a->object_type === 'user' && isset($rules[$a->rule]['days'])
                ? $this->userCondition($a->rule, $a->object_id, $rules[$a->rule], WorkshopParticipant::where('user_id', $a->object_id)->whereIn('status', Workshops::SEATED)->with('workshop')->latest('id')->first()?->workshop?->end_at)
                : true;
            if (! $still) {
                $a->forceFill(['status' => 'selesai', 'validation_note' => 'Otomatis: kondisi tidak lagi terpenuhi setelah data terlambat masuk', 'last_evaluated_at' => now()])->save();
                FollowUpTask::where('alert_id', $a->id)->whereNotIn('status', ['resolved', 'closed'])->each(fn ($t) => TaskLog::create(['task_id' => $t->id, 'note' => 'Alert sumber tidak lagi berlaku setelah evaluasi ulang; tinjau sebelum ditutup.', 'created_at' => now()]));
                $re++;
            } else {
                $a->forceFill(['last_evaluated_at' => now()])->save();
            }
        }
        return ['created' => $made, 'escalated' => $esc, 'reevaluated_closed' => $re];
    }

    /** CRM-02: petugas memvalidasi kondisi (mempertimbangkan jaringan, cuti, status akses). */
    public function validateAlert(Alert $a, bool $valid, string $note, User $actor): Alert
    {
        if (! in_array($a->status, ['baru', 'perlu_evaluasi'], true)) {
            abort(422, 'Alert sudah diproses.');
        }
        $a->forceFill(['status' => $valid ? 'divalidasi' : 'diabaikan', 'validated_by' => $actor->id, 'validated_at' => now(), 'validation_note' => $note])->save();
        AuditLog::record('alert_validasi', $a, null, ['valid' => $valid, 'catatan' => $note], $actor);
        return $a;
    }

    public function createTask(array $d, User $actor, Scope $scope): FollowUpTask
    {
        $alert = ! empty($d['alert_id']) ? Alert::findOrFail($d['alert_id']) : null;
        $schoolId = $d['school_id'] ?? $alert?->school_id;
        if ($schoolId && ! $scope->canSchool((int) $schoolId, $actor->isGov() ? 'followup' : 'aggregate')) {
            abort(403, 'Objek di luar wilayah kewenangan Anda.');
        }
        if (! $schoolId && $actor->isGov()) {
            abort(422, 'Tindak lanjut pemerintah wajib terkait sekolah dalam kewenangan.');
        }
        if ($alert && $alert->status === 'baru') {
            abort(422, 'Validasi alert terlebih dahulu sebelum membuat tugas (alert dibedakan dari tugas).');
        }
        $assignee = ! empty($d['assigned_to']) ? User::findOrFail($d['assigned_to']) : null;
        if ($assignee && $schoolId && ! Scope::for($assignee)->canSchool((int) $schoolId, $assignee->isGov() ? 'followup' : 'aggregate')) {
            abort(422, 'Penanggung jawab tidak memiliki kewenangan atas sekolah ini.');
        }
        return DB::transaction(function () use ($d, $actor, $alert, $schoolId, $assignee) {
            $t = FollowUpTask::create([
                'alert_id' => $alert?->id, 'category' => $d['category'] ?? ($alert?->rule ?? 'pendampingan'), 'title' => $d['title'],
                'object_type' => $alert?->object_type ?? ($d['object_type'] ?? null), 'object_id' => $alert?->object_id ?? ($d['object_id'] ?? null),
                'school_id' => $schoolId, 'region_id' => $schoolId ? \App\Models\School::whereKey($schoolId)->value('region_id') : null, 'program_id' => $alert?->program_id ?? ($d['program_id'] ?? null),
                'assigned_to' => $assignee?->id, 'created_by' => $actor->id, 'due_at' => $d['due_at'] ?? null, 'priority' => $d['priority'] ?? 'sedang',
                'status' => $assignee ? 'assigned' : 'open',
            ]);
            TaskLog::create(['task_id' => $t->id, 'actor_id' => $actor->id, 'from' => null, 'to' => $t->status, 'note' => 'Tugas dibuat', 'created_at' => now()]);
            if ($alert) {
                $alert->forceFill(['status' => 'ditugaskan'])->save();
            }
            AuditLog::record('tugas_dibuat', $t, null, $t->only(['title', 'assigned_to', 'school_id', 'due_at']), $actor);
            if ($assignee) {
                Notifier::send($assignee, 'Tugas pendampingan baru', $t->title, $assignee->isGov() ? '/pemerintah/tindak-lanjut' : '/app/pendampingan');
            }
            return $t;
        });
    }

    /** Pengguna tidak boleh menyelesaikan tugas di luar penugasannya. */
    public function moveTask(FollowUpTask $t, string $to, ?string $note, ?string $evidence, ?string $result, User $actor, ?int $assignTo = null): FollowUpTask
    {
        $isAssignee = $t->assigned_to === $actor->id;
        $isManager = Perm::can($actor, 'crm.edit') || ($actor->isGov() && $t->created_by === $actor->id);
        if (in_array($to, ['in_progress', 'resolved'], true) && ! $isAssignee) {
            abort(403, 'Hanya penanggung jawab tugas yang dapat mengerjakan/menyelesaikannya.');
        }
        if (in_array($to, ['assigned', 'closed', 'reopened'], true) && ! $isManager && ! ($to === 'reopened' && $isAssignee)) {
            abort(403, 'Anda tidak berwenang mengubah status tugas ini.');
        }
        if (! in_array($to, self::TASK_FLOW[$t->status] ?? [], true)) {
            abort(422, 'Perubahan status dari '.self::TASK_STATUSES[$t->status].' ke '.(self::TASK_STATUSES[$to] ?? $to).' tidak diizinkan.');
        }
        if ($to === 'resolved' && (! $result || mb_strlen(trim($result)) < 5)) {
            abort(422, 'Isi hasil tindak lanjut sebelum menandai terselesaikan.');
        }
        if ($to === 'assigned') {
            $a = User::findOrFail($assignTo ?? $t->assigned_to);
            if ($t->school_id && ! Scope::for($a)->canSchool($t->school_id, $a->isGov() ? 'followup' : 'aggregate')) {
                abort(422, 'Penanggung jawab tidak memiliki kewenangan atas sekolah ini.');
            }
            $t->assigned_to = $a->id;
        }
        $from = $t->status;
        $t->fill(array_filter(['status' => $to, 'evidence' => $evidence, 'result' => $result], fn ($v) => $v !== null));
        if ($to === 'closed') {
            $t->closed_at = now();
        }
        $t->save();
        TaskLog::create(['task_id' => $t->id, 'actor_id' => $actor->id, 'from' => $from, 'to' => $to, 'note' => $note, 'created_at' => now()]);
        if ($to === 'closed' && $t->alert_id) {
            Alert::whereKey($t->alert_id)->update(['status' => 'selesai']);
        }
        AuditLog::record('tugas_status', $t, ['status' => $from], ['status' => $to, 'catatan' => $note], $actor);
        return $t;
    }

    public function openTicket(array $d, User $actor): SupportTicket
    {
        $prio = $d['priority'] ?? 'sedang';
        return DB::transaction(function () use ($d, $actor, $prio) {
            $n = SupportTicket::lockForUpdate()->whereYear('created_at', now()->year)->count() + 1;
            $t = SupportTicket::create([
                'number' => 'TKT-'.now()->format('y').str_pad((string) $n, 5, '0', STR_PAD_LEFT), 'user_id' => $d['user_id'] ?? $actor->id,
                'organization_id' => $d['organization_id'] ?? null, 'school_id' => $d['school_id'] ?? null, 'category' => $d['category'], 'subject' => $d['subject'],
                'priority' => $prio, 'sla_due_at' => now()->addHours(config('hub.support_sla_hours')[$prio] ?? 24), 'status' => 'open',
            ]);
            TicketMessage::create(['ticket_id' => $t->id, 'author_id' => $actor->id, 'body' => $d['body'], 'attachment_path' => $d['attachment_path'] ?? null, 'attachment_name' => $d['attachment_name'] ?? null]);
            AuditLog::record('tiket_dibuat', $t, null, ['nomor' => $t->number, 'kategori' => $t->category], $actor);
            return $t;
        });
    }
}
