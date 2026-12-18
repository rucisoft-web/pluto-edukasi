<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WorkshopParticipant extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'workshop_participants';
    protected $guarded = [];
    protected $casts = ['verified_at' => 'datetime', 'confirmed_at' => 'datetime', 'completed_at' => 'datetime'];

    public function workshop() { return $this->belongsTo(Workshop::class); }
    public function user() { return $this->belongsTo(User::class); }
    public function school() { return $this->belongsTo(School::class); }
    public function attendances() { return $this->hasMany(WorkshopAttendance::class, 'participant_id'); }
    public function assessments() { return $this->hasMany(Assessment::class, 'participant_id'); }
    public function tasks() { return $this->hasMany(PracticeTask::class, 'participant_id'); }
    public function certificate() { return $this->hasOne(Certificate::class, 'participant_id'); }
    public function survey() { return $this->hasOne(WorkshopSurvey::class, 'participant_id'); }
    public function allocation() { return $this->hasOne(RoomAllocation::class, 'participant_id'); }
}
