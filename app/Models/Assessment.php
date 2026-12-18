<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Assessment extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'assessments';
    protected $guarded = [];
    protected $casts = ['score' => 'float', 'max_score' => 'float', 'passed' => 'boolean', 'taken_at' => 'datetime'];
}
