<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Certificate extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'certificates';
    protected $guarded = [];
    protected $casts = ['issued_at' => 'datetime', 'revoked_at' => 'datetime', 'snapshot' => 'array'];
    public function participant() { return $this->belongsTo(WorkshopParticipant::class, 'participant_id'); }
}
