<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CreditNote extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'credit_notes';
    protected $guarded = [];
    protected $casts = ['amount' => 'decimal:2'];
}
