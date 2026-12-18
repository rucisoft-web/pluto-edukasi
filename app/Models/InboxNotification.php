<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InboxNotification extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'notifications_inbox';
    protected $guarded = [];
    protected $casts = ['read_at' => 'datetime'];
}
