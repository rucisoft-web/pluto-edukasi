<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Instructor extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'instructors';
    protected $guarded = [];
    protected $casts = [];
}
