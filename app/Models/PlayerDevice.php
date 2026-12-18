<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlayerDevice extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'player_devices';
    protected $guarded = [];
    protected $casts = ['verified_ifp' => 'boolean', 'last_sync_at' => 'datetime'];
    public function school() { return $this->belongsTo(School::class); }
}
