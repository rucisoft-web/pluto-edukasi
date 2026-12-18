<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TaskLog extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'task_logs';
    protected $guarded = [];
    protected $casts = ['created_at' => 'datetime'];
    public $timestamps = false;
    public function actor() { return $this->belongsTo(User::class, 'actor_id'); }
}
