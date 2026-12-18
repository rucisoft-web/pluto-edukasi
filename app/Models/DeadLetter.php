<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DeadLetter extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'dead_letters';
    protected $guarded = [];
    protected $casts = ['payload' => 'array', 'replayed_at' => 'datetime'];
}
