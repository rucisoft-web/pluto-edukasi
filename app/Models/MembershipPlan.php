<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MembershipPlan extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'membership_plans';
    protected $guarded = [];
    protected $casts = ['price' => 'decimal:2', 'features' => 'array', 'effective_from' => 'date', 'effective_to' => 'date', 'active' => 'boolean'];
}
