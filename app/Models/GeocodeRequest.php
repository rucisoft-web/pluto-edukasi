<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GeocodeRequest extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'geocode_requests';
    protected $guarded = [];
    protected $casts = ['candidates' => 'array'];
}
