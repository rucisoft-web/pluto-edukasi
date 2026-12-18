<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SchoolRequest extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'school_requests';
    protected $guarded = [];
    protected $casts = ['handled_at' => 'datetime'];
    public function region() { return $this->belongsTo(Region::class); }
    public function requester() { return $this->belongsTo(User::class, 'requested_by'); }
}
