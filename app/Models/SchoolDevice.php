<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SchoolDevice extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'school_devices';
    protected $guarded = [];
    protected $casts = ['is_ifp' => 'boolean'];
    public function school() { return $this->belongsTo(School::class); }
    public function player() { return $this->belongsTo(PlayerDevice::class, 'player_device_id'); }
}
