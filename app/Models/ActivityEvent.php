<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ActivityEvent extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'activity_events';
    protected $guarded = [];
    protected $casts = ['occurred_at' => 'datetime', 'received_at' => 'datetime', 'local_date' => 'date:Y-m-d', 'meaningful' => 'boolean', 'late' => 'boolean', 'clock_skew' => 'boolean', 'metadata' => 'array'];
    public $timestamps = false;
}
