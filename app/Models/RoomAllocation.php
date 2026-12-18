<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RoomAllocation extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'room_allocations';
    protected $guarded = [];
    protected $casts = ['stay_from' => 'date', 'stay_to' => 'date'];
    public function room() { return $this->belongsTo(Room::class); }
    public function participant() { return $this->belongsTo(WorkshopParticipant::class, 'participant_id'); }
}
