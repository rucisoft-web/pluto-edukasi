<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Organization extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'organizations';
    protected $guarded = [];
    protected $casts = [];
    public function region() { return $this->belongsTo(Region::class); }
}
