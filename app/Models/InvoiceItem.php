<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InvoiceItem extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'invoice_items';
    protected $guarded = [];
    protected $casts = ['quantity' => 'decimal:2', 'unit_price' => 'decimal:2', 'discount' => 'decimal:2', 'tax_rate' => 'decimal:2', 'tax' => 'decimal:2', 'line_total' => 'decimal:2'];
}
