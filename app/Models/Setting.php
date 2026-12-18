<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'settings';
    protected $guarded = [];
    protected $casts = ['value' => 'array'];
    protected $primaryKey = 'key';
    public $incrementing = false;
    protected $keyType = 'string';
}
