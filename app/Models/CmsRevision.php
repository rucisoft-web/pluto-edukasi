<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CmsRevision extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'cms_revisions';
    public $timestamps = false;
    protected $guarded = [];
    protected $casts = ['snapshot' => 'array', 'created_at' => 'datetime'];

    public function user() { return $this->belongsTo(User::class); }
}
