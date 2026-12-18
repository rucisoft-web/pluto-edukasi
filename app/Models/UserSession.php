<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserSession extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'user_sessions';
    protected $guarded = [];
    protected $casts = ['started_at' => 'datetime', 'ended_at' => 'datetime'];
}
