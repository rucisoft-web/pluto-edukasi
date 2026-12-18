<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TeacherSchoolHistory extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'teacher_school_histories';
    protected $guarded = [];
    protected $casts = ['valid_from' => 'date', 'valid_to' => 'date'];
    public function school() { return $this->belongsTo(School::class); }
    public function user() { return $this->belongsTo(User::class); }
}
