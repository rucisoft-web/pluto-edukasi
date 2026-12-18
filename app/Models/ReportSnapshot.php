<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReportSnapshot extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'report_snapshots';
    protected $guarded = [];
    protected $casts = ['scope' => 'array', 'params' => 'array', 'period_from' => 'date', 'period_to' => 'date', 'completed_at' => 'datetime'];
    public function user() { return $this->belongsTo(User::class); }
}
