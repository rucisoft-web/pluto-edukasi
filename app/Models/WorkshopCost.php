<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WorkshopCost extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'workshop_costs';
    protected $guarded = [];
    protected $casts = ['planned_amount' => 'decimal:2', 'actual_amount' => 'decimal:2', 'approved_at' => 'datetime'];
}
