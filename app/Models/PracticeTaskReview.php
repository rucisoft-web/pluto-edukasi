<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PracticeTaskReview extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'practice_task_reviews';
    protected $guarded = [];
    protected $casts = ['rubric_scores' => 'array', 'created_at' => 'datetime'];
    public $timestamps = false;
}
