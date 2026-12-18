<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IdentityConflict extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'identity_conflicts';
    protected $guarded = [];
    protected $casts = ['payload' => 'array'];
    public function user() { return $this->belongsTo(User::class); }
    public function candidate() { return $this->belongsTo(User::class, 'candidate_user_id'); }
}
