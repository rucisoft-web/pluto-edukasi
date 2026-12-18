<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KpiTarget extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'kpi_targets';
    protected $guarded = [];
    protected $casts = ['value' => 'float'];
}
