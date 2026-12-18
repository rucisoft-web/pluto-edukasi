<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KpiActual extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'kpi_actuals';
    protected $guarded = [];
    protected $casts = ['numerator' => 'float', 'denominator' => 'float', 'value' => 'float', 'calculated_at' => 'datetime'];
    public $timestamps = false;
}
