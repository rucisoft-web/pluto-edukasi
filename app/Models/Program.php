<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Program extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'programs';
    protected $guarded = [];
    protected $casts = ['levels' => 'array', 'pass_policy' => 'array', 'budget' => 'decimal:2', 'period_start' => 'date', 'period_end' => 'date'];

    public function owner() { return $this->belongsTo(Organization::class, 'organization_id'); }
    public function sponsor() { return $this->belongsTo(Organization::class, 'sponsor_id'); }
    public function region() { return $this->belongsTo(Region::class); }
    public function workshops() { return $this->hasMany(Workshop::class); }
}
