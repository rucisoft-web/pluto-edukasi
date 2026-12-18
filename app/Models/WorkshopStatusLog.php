<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WorkshopStatusLog extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'workshop_status_logs';
    protected $guarded = [];
    protected $casts = ['created_at' => 'datetime'];
    public $timestamps = false;
    public function actor() { return $this->belongsTo(User::class, 'actor_id'); }
}
