<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentAllocation extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'payment_allocations';
    protected $guarded = [];
    protected $casts = ['amount' => 'decimal:2'];
    public function payment() { return $this->belongsTo(Payment::class); }
    public function invoice() { return $this->belongsTo(Invoice::class); }
}
