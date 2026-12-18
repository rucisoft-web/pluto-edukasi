<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KpiDefinition extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'kpi_definitions';
    protected $guarded = [];
    protected $casts = ['default_target' => 'float', 'government_visible' => 'boolean'];
}
