<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MembershipSeat extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'membership_seats';
    protected $guarded = [];
    protected $casts = ['valid_from' => 'date', 'valid_to' => 'date'];
    public function membership() { return $this->belongsTo(Membership::class); }
    public function user() { return $this->belongsTo(User::class); }
}
