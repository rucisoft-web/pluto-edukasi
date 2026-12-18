<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TeacherProfile extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'teacher_profiles';
    protected $guarded = [];
    protected $casts = ['privacy_accepted_at' => 'datetime'];
    public function user() { return $this->belongsTo(User::class); }
}
