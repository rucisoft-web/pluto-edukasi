<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CmsInquiry extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'cms_inquiries';
    protected $guarded = [];
    protected $casts = ['handled_at' => 'datetime'];

    public function product() { return $this->belongsTo(CmsProduct::class, 'product_id'); }
    public function handler() { return $this->belongsTo(User::class, 'handled_by'); }
}
