<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PracticeTask extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'practice_tasks';
    protected $guarded = [];
    protected $casts = ['score' => 'float', 'rubric_scores' => 'array', 'reviewed_at' => 'datetime'];
    public function reviews() { return $this->hasMany(PracticeTaskReview::class, 'task_id')->orderBy('id'); }
    public function participant() { return $this->belongsTo(WorkshopParticipant::class, 'participant_id'); }
}
