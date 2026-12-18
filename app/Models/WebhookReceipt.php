<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WebhookReceipt extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'webhook_receipts';
    protected $guarded = [];
    protected $casts = ['payload' => 'array', 'signature_ok' => 'boolean', 'processed_at' => 'datetime'];
}
