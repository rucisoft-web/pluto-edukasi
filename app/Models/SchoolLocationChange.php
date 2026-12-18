<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SchoolLocationChange extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'school_location_changes';
    protected $guarded = [];
    protected $casts = ['created_at' => 'datetime'];
    public $timestamps = false;
    public function actor() { return $this->belongsTo(User::class, 'actor_id'); }
}
