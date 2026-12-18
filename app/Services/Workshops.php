<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Room;
use App\Models\RoomAllocation;
use App\Models\School;
use App\Models\User;
use App\Models\Workshop;
use App\Models\WorkshopAttendance;
use App\Models\WorkshopParticipant;
use App\Models\WorkshopSession;
use App\Models\WorkshopStatusLog;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Bab 4 & 5: workshop, sesi, kuota, daftar tunggu, rooming list. */
class Workshops
{
    public const STATUSES = ['draft' => 'Draft', 'diajukan' => 'Diajukan', 'disetujui' => 'Disetujui', 'registrasi' => 'Registrasi', 'berlangsung' => 'Berlangsung', 'selesai' => 'Selesai', 'dievaluasi' => 'Dievaluasi', 'batal' => 'Batal'];
    public const NEXT = ['draft' => ['diajukan'], 'diajukan' => ['disetujui', 'draft'], 'disetujui' => ['registrasi'], 'registrasi' => ['berlangsung'], 'berlangsung' => ['selesai'], 'selesai' => ['dievaluasi'], 'dievaluasi' => [], 'batal' => []];
    public const CANCELLABLE = ['draft', 'diajukan', 'disetujui', 'registrasi', 'berlangsung'];
    public const P_STATUSES = ['pending' => 'Menunggu verifikasi', 'verified' => 'Terverifikasi', 'confirmed' => 'Terkonfirmasi', 'waitlisted' => 'Daftar tunggu', 'attended' => 'Hadir', 'completed' => 'Lulus/selesai', 'rejected' => 'Ditolak', 'cancelled' => 'Dibatalkan'];
    public const SEATED = ['confirmed', 'attended', 'completed'];

    public function transition(Workshop $w, string $to, ?User $actor, ?string $reason = null): Workshop
    {
        return DB::transaction(function () use ($w, $to, $actor, $reason) {
            $w = Workshop::lockForUpdate()->findOrFail($w->id);
            $from = $w->status;
            if ($to === 'batal') {
                if (! in_array($from, self::CANCELLABLE, true)) {
                    abort(422, 'Workshop berstatus '.self::STATUSES[$from].' tidak dapat dibatalkan.');
                }
                if (! $reason || mb_strlen(trim($reason)) < 5) {
                    abort(422, 'Alasan pembatalan wajib diisi (min. 5 karakter).');
                }
            } elseif (! in_array($to, self::NEXT[$from] ?? [], true)) {
                abort(422, 'Perubahan status dari '.self::STATUSES[$from].' ke '.(self::STATUSES[$to] ?? $to).' tidak diizinkan.');
            }
            if ($to === 'registrasi' && ! $w->sessions()->exists()) {
                abort(422, 'Susun jadwal sesi terlebih dahulu sebelum membuka registrasi.');
            }
            if ($to === 'berlangsung') {
                $w->policy_locked_at = now(); // kebijakan kelulusan terkunci setelah kegiatan dimulai
            }
            if ($to === 'selesai' && ! $w->reconciled_at) {
                abort(422, 'Workshop hanya dapat diselesaikan setelah sesi dan daftar peserta direkonsiliasi.');
            }
            $w->status = $to;
            if ($to === 'batal') {
                $w->cancel_reason = $reason;
            }
            $w->save();
            WorkshopStatusLog::create(['workshop_id' => $w->id, 'from' => $from, 'to' => $to, 'reason' => $reason, 'actor_id' => $actor?->id, 'created_at' => now()]);
            AuditLog::record('status_workshop', $w, ['status' => $from], ['status' => $to, 'alasan' => $reason], $actor);
            return $w;
        });
    }

    /** Rekonsiliasi: total JP sesi sama dengan JP workshop, tidak ada registrasi menggantung, status hadir diperbarui. */
    public function reconcile(Workshop $w, User $actor): array
    {
        $issues = [];
        $jp = (int) $w->sessions()->sum('jp');
        if ($jp !== (int) $w->jp) {
            $issues[] = "Total JP sesi ($jp) belum sama dengan JP workshop ({$w->jp}).";
        }
        $hanging = $w->participants()->whereIn('status', ['pending', 'verified'])->count();
        if ($hanging) {
            $issues[] = "$hanging registrasi masih menunggu verifikasi/konfirmasi.";
        }
        if ($w->sessions()->where('ends_at', '>', now())->exists()) {
            $issues[] = 'Masih ada sesi yang belum berakhir.';
        }
        if ($issues) {
            return ['ok' => false, 'issues' => $issues];
        }
        DB::transaction(function () use ($w, $actor) {
            $ids = $w->participants()->where('status', 'confirmed')->pluck('id');
            $withAtt = WorkshopAttendance::whereIn('participant_id', $ids)->where('status', 'hadir')->distinct()->pluck('participant_id');
            WorkshopParticipant::whereIn('id', $withAtt)->update(['status' => 'attended']);
            $w->forceFill(['reconciled_at' => now()])->save();
            AuditLog::record('rekonsiliasi_workshop', $w, null, ['peserta_hadir' => $withAtt->count(), 'tanpa_kehadiran' => $ids->count() - $withAtt->count()], $actor);
        });
        return ['ok' => true, 'issues' => []];
    }

    /** WS-04: tolak benturan ruang (lokasi sama) dan narasumber, serta sesi di luar tanggal workshop. */
    public function sessionConflicts(Workshop $w, array $data, ?int $ignoreId = null): array
    {
        $start = Carbon::parse($data['starts_at']);
        $end = Carbon::parse($data['ends_at']);
        $out = [];
        if ($end->lte($start)) {
            $out[] = 'Waktu selesai harus setelah waktu mulai.';
        }
        if ($start->lt($w->start_at) || $end->gt($w->end_at)) {
            $out[] = 'Sesi berada di luar rentang tanggal workshop.';
        }
        $overlap = fn ($q) => $q->where('starts_at', '<', $end)->where('ends_at', '>', $start)->when($ignoreId, fn ($x) => $x->where('id', '!=', $ignoreId));
        if (! empty($data['room'])) {
            $q = WorkshopSession::query()->where('room', $data['room'])
                ->whereIn('workshop_id', Workshop::select('id')->where('status', '!=', 'batal')->where(fn ($x) => $w->venue_name ? $x->where('venue_name', $w->venue_name) : $x->where('id', $w->id)));
            if ($c = $overlap($q)->with('workshop')->first()) {
                $out[] = "Ruang {$data['room']} sudah dipakai sesi \"{$c->title}\" ({$c->workshop->code}) pada ".$c->starts_at->timezone($w->timezone)->format('d-m H:i').'.';
            }
        }
        if (! empty($data['instructor_id'])) {
            $q = WorkshopSession::query()->where('instructor_id', $data['instructor_id'])->whereIn('workshop_id', Workshop::select('id')->where('status', '!=', 'batal'));
            if ($c = $overlap($q)->with('workshop')->first()) {
                $out[] = "Narasumber sudah mengisi sesi \"{$c->title}\" ({$c->workshop->code}) pada waktu yang sama.";
            }
        }
        return $out;
    }

    public function saveSession(Workshop $w, array $data, ?WorkshopSession $s, User $actor): WorkshopSession
    {
        if ($c = $this->sessionConflicts($w, $data, $s?->id)) {
            throw new HttpException(422, implode(' ', $c));
        }
        $before = $s?->toArray();
        $s = $s ?: new WorkshopSession(['workshop_id' => $w->id]);
        $s->fill($data)->save();
        AuditLog::record($before ? 'sesi_diubah' : 'sesi_dibuat', $s, $before, $s->toArray(), $actor);
        return $s;
    }

    // ---------------------------------------------------------------- Registrasi

    /** Status awal sekolah peserta: sekolah belum terverifikasi → pending (diperiksa petugas sebelum konfirmasi). */
    public function register(Workshop $w, User $user, ?School $school, array $extra = [], string $source = 'registrasi', ?User $actor = null): WorkshopParticipant
    {
        if ($w->status !== 'registrasi' || ($w->registration_closes_at && $w->registration_closes_at->isPast())) {
            throw new HttpException(409, 'Registrasi workshop ini tidak dibuka.');
        }
        $program = $w->program;
        if ($school && $program && ! in_array($school->level, $program->levels ?? [], true)) {
            throw new HttpException(422, 'Jenjang sekolah tidak termasuk sasaran program ini.');
        }
        try {
            return DB::transaction(function () use ($w, $user, $school, $extra, $source, $actor) {
                Workshop::lockForUpdate()->find($w->id); // serialisasi kuota per workshop
                if (WorkshopParticipant::where('workshop_id', $w->id)->where('user_id', $user->id)->exists()) {
                    throw new HttpException(409, 'Anda sudah terdaftar pada workshop ini.');
                }
                $other = WorkshopParticipant::where('user_id', $user->id)->whereIn('status', ['pending', 'verified', 'confirmed', 'waitlisted'])
                    ->whereHas('workshop', fn ($q) => $q->where('program_id', $w->program_id)->whereNotIn('status', ['batal', 'selesai', 'dievaluasi']))->first();
                if ($other) {
                    throw new HttpException(409, 'Anda sudah terdaftar pada angkatan lain program ini ('.$other->workshop->code.'). Hubungi panitia untuk pindah angkatan.');
                }
                $p = WorkshopParticipant::create([
                    'workshop_id' => $w->id, 'user_id' => $user->id, 'school_id' => $school?->id, 'status' => 'pending', 'source' => $source,
                    'position' => $extra['position'] ?? null, 'grade_subject' => $extra['grade_subject'] ?? null,
                ]);
                AuditLog::record('registrasi_workshop', $p, null, ['workshop' => $w->code, 'user' => $user->uuid, 'sumber' => $source], $actor ?? $user);
                if ($school && $school->status === 'terverifikasi' && $user->email_verified_at) {
                    $this->reserve($p, $w, $actor ?? $user);
                }
                return $p->fresh();
            }, 3);
        } catch (QueryException $e) {
            if (str_contains(strtolower($e->getMessage()), 'unique') || $e->getCode() === '23000') {
                throw new HttpException(409, 'Anda sudah terdaftar pada workshop ini.');
            }
            throw $e;
        }
    }

    /** WS-05: reservasi kuota atomik saat verifikasi peserta. Harus dipanggil di dalam transaksi dengan workshop terkunci. */
    private function reserve(WorkshopParticipant $p, Workshop $w, ?User $actor): void
    {
        $seated = WorkshopParticipant::where('workshop_id', $w->id)->whereIn('status', self::SEATED)->count();
        if ($seated < $w->capacity) {
            $p->forceFill(['status' => 'confirmed', 'verified_at' => $p->verified_at ?? now(), 'confirmed_at' => now(), 'waitlist_no' => null])->save();
            Notifier::send($p->user, 'Pendaftaran workshop terkonfirmasi', "Anda terdaftar pada {$w->name} ({$w->code}), ".$w->start_at->timezone($w->timezone)->translatedFormat('j F Y').'.', '/app');
        } else {
            $no = (int) WorkshopParticipant::where('workshop_id', $w->id)->where('status', 'waitlisted')->max('waitlist_no') + 1;
            $p->forceFill(['status' => 'waitlisted', 'verified_at' => $p->verified_at ?? now(), 'waitlist_no' => $no])->save();
            Notifier::send($p->user, 'Masuk daftar tunggu workshop', "Kuota {$w->code} penuh. Anda berada di daftar tunggu nomor $no.", '/app');
        }
        AuditLog::record('kuota_workshop', $p, null, ['status' => $p->status, 'waitlist_no' => $p->waitlist_no], $actor);
    }

    /** Petugas memverifikasi peserta pending (sekolah/identitas sudah diperiksa). */
    public function verify(WorkshopParticipant $p, User $actor): WorkshopParticipant
    {
        return DB::transaction(function () use ($p, $actor) {
            $w = Workshop::lockForUpdate()->findOrFail($p->workshop_id);
            $p = WorkshopParticipant::lockForUpdate()->findOrFail($p->id);
            if ($p->status !== 'pending' && $p->status !== 'verified') {
                abort(422, 'Peserta tidak dalam status menunggu verifikasi.');
            }
            if (! $p->school_id || School::find($p->school_id)?->status !== 'terverifikasi') {
                abort(422, 'Sekolah peserta belum terverifikasi. Selesaikan antrean verifikasi sekolah dahulu.');
            }
            if (\App\Models\IdentityConflict::where('user_id', $p->user_id)->where('status', 'menunggu')->exists()) {
                abort(422, 'Masih ada konflik identitas yang belum diperiksa untuk peserta ini.');
            }
            $p->forceFill(['verified_at' => now()])->save();
            $this->reserve($p, $w, $actor);
            return $p->fresh();
        });
    }

    public function setStatus(WorkshopParticipant $p, string $to, string $reason, User $actor): WorkshopParticipant
    {
        if (! in_array($to, ['rejected', 'cancelled'], true)) {
            abort(422, 'Status tidak dikenal.');
        }
        if (mb_strlen(trim($reason)) < 5) {
            abort(422, 'Alasan wajib diisi (min. 5 karakter).');
        }
        return DB::transaction(function () use ($p, $to, $reason, $actor) {
            $w = Workshop::lockForUpdate()->findOrFail($p->workshop_id);
            $p = WorkshopParticipant::lockForUpdate()->findOrFail($p->id);
            $was = $p->status;
            if (in_array($was, ['completed', 'rejected', 'cancelled'], true)) {
                abort(422, 'Status peserta tidak dapat diubah lagi.');
            }
            $p->forceFill(['status' => $to, 'status_reason' => $reason, 'waitlist_no' => null])->save();
            RoomAllocation::where('participant_id', $p->id)->delete();
            AuditLog::record('status_peserta', $p, ['status' => $was], ['status' => $to, 'alasan' => $reason], $actor);
            if (in_array($was, self::SEATED, true)) {
                $this->promoteWaitlist($w, $actor);
            }
            return $p;
        });
    }

    private function promoteWaitlist(Workshop $w, ?User $actor): void
    {
        $next = WorkshopParticipant::where('workshop_id', $w->id)->where('status', 'waitlisted')->orderBy('waitlist_no')->lockForUpdate()->first();
        if ($next) {
            $this->reserve($next, $w, $actor);
        }
    }

    /** REG-05: pindah angkatan dengan audit; kuota tujuan diperiksa secara atomik. */
    public function move(WorkshopParticipant $p, Workshop $target, string $reason, User $actor): WorkshopParticipant
    {
        if ($target->id === $p->workshop_id) {
            abort(422, 'Angkatan tujuan sama dengan angkatan sekarang.');
        }
        if ($target->program_id !== $p->workshop->program_id || ! in_array($target->status, ['disetujui', 'registrasi'], true)) {
            abort(422, 'Angkatan tujuan harus dalam program yang sama dan belum berlangsung.');
        }
        return DB::transaction(function () use ($p, $target, $reason, $actor) {
            $ids = [$p->workshop_id, $target->id];
            sort($ids);
            Workshop::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
            $p = WorkshopParticipant::lockForUpdate()->findOrFail($p->id);
            if (WorkshopParticipant::where('workshop_id', $target->id)->where('user_id', $p->user_id)->exists()) {
                abort(409, 'Peserta sudah terdaftar di angkatan tujuan.');
            }
            if (WorkshopAttendance::where('participant_id', $p->id)->exists()) {
                abort(422, 'Peserta sudah memiliki catatan kehadiran di angkatan ini.');
            }
            $old = $p->workshop;
            $wasSeated = in_array($p->status, self::SEATED, true);
            RoomAllocation::where('participant_id', $p->id)->delete();
            $p->forceFill(['workshop_id' => $target->id, 'status' => 'verified', 'waitlist_no' => null, 'status_reason' => $reason])->save();
            AuditLog::record('pindah_angkatan', $p, ['workshop' => $old->code], ['workshop' => $target->code, 'alasan' => $reason], $actor);
            $this->reserve($p, $target, $actor);
            if ($wasSeated) {
                $this->promoteWaitlist($old, $actor);
            }
            return $p->fresh();
        });
    }

    // ---------------------------------------------------------------- Rooming list (WS-06)

    public function allocate(Room $room, WorkshopParticipant $p, string $from, string $to, ?string $needs, ?string $diet, User $actor): RoomAllocation
    {
        $from = Carbon::parse($from)->toDateString();
        $to = Carbon::parse($to)->toDateString();
        if ($to <= $from) {
            abort(422, 'Tanggal check-out harus setelah check-in.');
        }
        if ($p->workshop_id !== $room->workshop_id) {
            abort(422, 'Peserta bukan dari workshop kamar ini.');
        }
        if (! in_array($p->status, self::SEATED, true)) {
            abort(422, 'Hanya peserta terkonfirmasi yang dapat dialokasikan kamar.');
        }
        return DB::transaction(function () use ($room, $p, $from, $to, $needs, $diet, $actor) {
            $room = Room::lockForUpdate()->findOrFail($room->id);
            $mine = RoomAllocation::where('participant_id', $p->id)->where('stay_from', '<', $to)->where('stay_to', '>', $from)->first();
            if ($mine) {
                abort(422, 'Peserta sudah memiliki alokasi kamar pada tanggal yang bertabrakan (kamar '.$mine->room->number.').');
            }
            $d = Carbon::parse($from);
            while ($d->toDateString() < $to) {
                $night = $d->toDateString();
                $n = RoomAllocation::where('room_id', $room->id)->where('stay_from', '<=', $night)->where('stay_to', '>', $night)->count();
                if ($n >= $room->capacity) {
                    abort(422, "Kamar {$room->number} sudah penuh pada malam $night (kapasitas {$room->capacity}).");
                }
                $d->addDay();
            }
            $a = RoomAllocation::create(['room_id' => $room->id, 'participant_id' => $p->id, 'stay_from' => $from, 'stay_to' => $to, 'special_needs' => $needs ? mb_substr($needs, 0, 120) : null, 'diet' => $diet]);
            AuditLog::record('alokasi_kamar', $a, null, ['kamar' => $room->number, 'peserta' => $p->id, 'dari' => $from, 'sampai' => $to], $actor);
            return $a;
        });
    }

    /** Alokasi otomatis peserta terkonfirmasi yang belum punya kamar, per sekolah berurutan. */
    public function autoAllocate(Workshop $w, User $actor): array
    {
        $from = $w->start_at->timezone($w->timezone)->toDateString();
        $to = $w->end_at->timezone($w->timezone)->toDateString();
        $ps = $w->participants()->whereIn('status', self::SEATED)->whereDoesntHave('allocation')->orderBy('school_id')->orderBy('id')->get();
        $done = 0;
        $failed = 0;
        foreach ($ps as $p) {
            $room = $w->rooms()->withCount(['allocations'])->get()->first(fn ($r) => $r->allocations_count < $r->capacity);
            if (! $room) {
                $failed++;
                continue;
            }
            $this->allocate($room, $p, $from, $to, null, null, $actor);
            $done++;
        }
        return ['allocated' => $done, 'unallocated' => $failed];
    }

    /** Ringkasan kamar-malam dan konsumsi. */
    public function roomingSummary(Workshop $w): array
    {
        $allocs = RoomAllocation::whereIn('room_id', $w->rooms()->select('id'))->get();
        $nights = 0;
        $perDay = [];
        foreach ($allocs as $a) {
            $d = $a->stay_from->copy();
            while ($d->lt($a->stay_to)) {
                $nights++;
                $perDay[$d->toDateString()] = ($perDay[$d->toDateString()] ?? 0) + 1;
                $d->addDay();
            }
        }
        $rooms = $w->rooms()->count();
        $nightsRoom = 0;
        foreach ($w->rooms()->with('allocations')->get() as $r) {
            $set = [];
            foreach ($r->allocations as $a) {
                $d = $a->stay_from->copy();
                while ($d->lt($a->stay_to)) {
                    $set[$d->toDateString()] = 1;
                    $d->addDay();
                }
            }
            $nightsRoom += count($set);
        }
        $diet = $allocs->whereNotNull('diet')->groupBy('diet')->map->count();
        ksort($perDay);
        return ['rooms' => $rooms, 'allocated' => $allocs->count(), 'person_nights' => $nights, 'room_nights' => $nightsRoom, 'per_night' => $perDay, 'diet' => $diet];
    }
}
