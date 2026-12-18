<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class School extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'schools';
    protected $guarded = [];
    protected $casts = ['lat' => 'float', 'lng' => 'float', 'counts_as_of' => 'date', 'location_verified_at' => 'datetime', 'verified_at' => 'datetime', 'is_demo' => 'boolean'];

    public function region() { return $this->belongsTo(Region::class); }
    public function devices() { return $this->hasMany(SchoolDevice::class); }
    public function locationChanges() { return $this->hasMany(SchoolLocationChange::class); }
}
