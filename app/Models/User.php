<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Str;

class User extends Authenticatable
{
    use \App\Models\Concerns\LocalDates;
    protected $guarded = [];
    protected $hidden = ['password', 'remember_token', 'mfa_secret'];
    protected $casts = [
        'password' => 'hashed', 'mfa_secret' => 'encrypted', 'mfa_enabled_at' => 'datetime', 'email_verified_at' => 'datetime',
        'last_login_at' => 'datetime', 'marketing_opt_out' => 'boolean',
    ];

    public const INTERNAL_ROLES = [
        'superadmin' => 'Admin PT SEN', 'program' => 'Pengelola program', 'finance' => 'Keuangan',
        'support' => 'Dukungan', 'content' => 'Konten & situs', 'analyst' => 'Analis data',
    ];
    public const ROLE_LABELS = self::INTERNAL_ROLES + ['guru' => 'Guru', 'pejabat' => 'Pejabat pemerintah', 'eo' => 'Event Organizer'];

    protected static function booted(): void
    {
        static::creating(function (User $u) {
            $u->uuid = $u->uuid ?: (string) Str::uuid();
            $u->email = strtolower($u->email);
        });
    }

    public function profile() { return $this->hasOne(TeacherProfile::class); }
    public function organization() { return $this->belongsTo(Organization::class); }
    public function schoolHistories() { return $this->hasMany(TeacherSchoolHistory::class)->orderByDesc('valid_from'); }
    public function assignments() { return $this->hasMany(GovernmentAssignment::class); }
    public function participations() { return $this->hasMany(WorkshopParticipant::class); }
    public function seats() { return $this->hasMany(MembershipSeat::class); }

    public function isInternal(): bool { return $this->kind === 'internal'; }
    public function isGov(): bool { return $this->kind === 'pemerintah'; }
    public function isTeacher(): bool { return $this->kind === 'guru'; }
    public function isEo(): bool { return $this->kind === 'eo'; }
    public function requiresMfa(): bool { return in_array($this->kind, ['internal', 'pemerintah'], true); }

    /** Sekolah guru pada tanggal tertentu (MD-04). */
    public function schoolAt($date = null): ?School
    {
        $d = ($date ? \Illuminate\Support\Carbon::parse($date) : now())->toDateString();
        $h = TeacherSchoolHistory::with('school')->where('user_id', $this->id)->where('valid_from', '<=', $d)
            ->where(fn ($q) => $q->whereNull('valid_to')->orWhere('valid_to', '>=', $d))->orderByDesc('valid_from')->first();
        return $h?->school;
    }

    public function currentSchoolId(): ?int
    {
        return TeacherSchoolHistory::where('user_id', $this->id)->whereNull('valid_to')->orderByDesc('valid_from')->value('school_id');
    }

    public function activeAssignments()
    {
        $today = now()->toDateString();
        return $this->assignments()->where('status', 'aktif')->where('valid_from', '<=', $today)
            ->where(fn ($q) => $q->whereNull('valid_to')->orWhere('valid_to', '>=', $today));
    }

    public function roleLabel(): string
    {
        if ($this->isGov()) {
            $a = $this->activeAssignments()->first();
            return $a?->position_title ?: 'Pejabat (belum ada penugasan aktif)';
        }
        return self::ROLE_LABELS[$this->role] ?? $this->role;
    }
}
