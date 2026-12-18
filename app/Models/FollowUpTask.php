<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FollowUpTask extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'follow_up_tasks';
    protected $guarded = [];
    protected $casts = ['due_at' => 'date', 'closed_at' => 'datetime'];
    public function alert() { return $this->belongsTo(Alert::class); }
    public function assignee() { return $this->belongsTo(User::class, 'assigned_to'); }
    public function school() { return $this->belongsTo(School::class); }
    public function logs() { return $this->hasMany(TaskLog::class, 'task_id')->orderBy('id'); }
}
