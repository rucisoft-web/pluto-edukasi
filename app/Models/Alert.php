<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Alert extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'alerts';
    protected $guarded = [];
    protected $casts = ['details' => 'array', 'validated_at' => 'datetime', 'last_evaluated_at' => 'datetime'];
    public function school() { return $this->belongsTo(School::class); }
    public function tasks() { return $this->hasMany(FollowUpTask::class); }
}
