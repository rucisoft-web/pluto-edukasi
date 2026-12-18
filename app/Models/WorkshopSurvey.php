<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WorkshopSurvey extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'workshop_surveys';
    protected $guarded = [];
    protected $casts = [];
}
