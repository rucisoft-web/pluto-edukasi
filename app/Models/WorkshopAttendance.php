<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WorkshopAttendance extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'workshop_attendances';
    protected $guarded = [];
    protected $casts = ['checked_at' => 'datetime'];
    public function participant() { return $this->belongsTo(WorkshopParticipant::class, 'participant_id'); }
    public function session() { return $this->belongsTo(WorkshopSession::class, 'session_id'); }
}
