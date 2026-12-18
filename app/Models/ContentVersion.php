<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ContentVersion extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'content_versions';
    protected $guarded = [];
    protected $casts = ['validated_at' => 'datetime', 'created_at' => 'datetime'];
    public $timestamps = false;
}
