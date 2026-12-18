<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SyncLog extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'sync_logs';
    protected $guarded = [];
    protected $casts = ['result' => 'array', 'received_at' => 'datetime'];
    public $timestamps = false;
}
