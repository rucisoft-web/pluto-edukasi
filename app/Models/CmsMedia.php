<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CmsMedia extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'cms_media';
    protected $guarded = [];
    protected $hidden = ['disk_path'];
    protected $appends = ['url'];

    public function getUrlAttribute(): string
    {
        $ext = pathinfo($this->disk_path, PATHINFO_EXTENSION);
        return '/media/'.$this->id.'.'.$ext;
    }
}
