<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Communication extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'communications';
    protected $guarded = [];
    protected $casts = ['sent_at' => 'datetime'];
}
