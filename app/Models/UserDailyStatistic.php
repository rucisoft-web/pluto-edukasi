<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserDailyStatistic extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'user_daily_statistics';
    protected $guarded = [];
    protected $casts = ['local_date' => 'date:Y-m-d'];
}
