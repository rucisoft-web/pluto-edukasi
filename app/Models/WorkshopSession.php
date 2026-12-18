<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WorkshopSession extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'workshop_sessions';
    protected $guarded = [];
    protected $casts = ['starts_at' => 'datetime', 'ends_at' => 'datetime'];
    public function workshop() { return $this->belongsTo(Workshop::class); }
    public function instructor() { return $this->belongsTo(Instructor::class); }
}
