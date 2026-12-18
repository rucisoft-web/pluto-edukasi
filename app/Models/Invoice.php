<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Invoice extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'invoices';
    protected $guarded = [];
    protected $casts = ['issued_at' => 'datetime', 'due_at' => 'date', 'period_start' => 'date', 'period_end' => 'date', 'subtotal' => 'decimal:2', 'discount' => 'decimal:2', 'tax' => 'decimal:2', 'total' => 'decimal:2', 'paid_amount' => 'decimal:2', 'credit_amount' => 'decimal:2'];

    public function items() { return $this->hasMany(InvoiceItem::class); }
    public function membership() { return $this->belongsTo(Membership::class); }
    public function allocations() { return $this->hasMany(PaymentAllocation::class); }
    public function credits() { return $this->hasMany(CreditNote::class); }
    public function payerOrg() { return $this->belongsTo(Organization::class, 'payer_org_id'); }
}
