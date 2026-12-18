<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'payments';
    protected $guarded = [];
    protected $casts = ['amount' => 'decimal:2', 'paid_at' => 'datetime', 'verified_at' => 'datetime'];
    public function allocations() { return $this->hasMany(PaymentAllocation::class); }
}
