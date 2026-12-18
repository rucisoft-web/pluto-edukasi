<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GovernmentAccessScope extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'government_access_scopes';
    protected $guarded = [];
    protected $casts = [];
    public function region() { return $this->belongsTo(Region::class); }
    public function school() { return $this->belongsTo(School::class); }
    public function program() { return $this->belongsTo(Program::class); }
}
