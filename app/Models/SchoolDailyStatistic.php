<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SchoolDailyStatistic extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'school_daily_statistics';
    protected $guarded = [];
    protected $casts = ['local_date' => 'date:Y-m-d'];
}
