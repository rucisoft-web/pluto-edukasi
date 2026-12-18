<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Room extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'rooms';
    protected $guarded = [];
    protected $casts = [];
    public function allocations() { return $this->hasMany(RoomAllocation::class); }
}
