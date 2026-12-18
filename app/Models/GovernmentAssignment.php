<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GovernmentAssignment extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'government_assignments';
    protected $guarded = [];
    protected $casts = ['valid_from' => 'date', 'valid_to' => 'date', 'approved_at' => 'datetime', 'revoked_at' => 'datetime'];
    public function user() { return $this->belongsTo(User::class); }
    public function organization() { return $this->belongsTo(Organization::class); }
    public function scopes() { return $this->hasMany(GovernmentAccessScope::class, 'assignment_id'); }
}
