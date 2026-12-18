<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CmsProduct extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'cms_products';
    protected $guarded = [];
    protected $casts = ['audiences' => 'array', 'features' => 'array', 'faqs' => 'array', 'gallery' => 'array', 'published_at' => 'datetime'];

    public function hero() { return $this->belongsTo(CmsMedia::class, 'hero_media_id'); }
    public function posts() { return $this->hasMany(CmsPost::class, 'product_id'); }
    public function editor() { return $this->belongsTo(User::class, 'updated_by'); }

    public function scopePublished($q) { return $q->where('status', 'terbit')->where(fn ($x) => $x->whereNull('published_at')->orWhere('published_at', '<=', now())); }

    public function isLive(): bool { return $this->status === 'terbit' && (! $this->published_at || $this->published_at->lte(now())); }

    /** Media galeri dalam urutan tersimpan. */
    public function galleryMedia()
    {
        $ids = array_values(array_filter((array) $this->gallery, 'is_numeric'));
        if (! $ids) {
            return collect();
        }
        $m = CmsMedia::whereIn('id', $ids)->get()->keyBy('id');
        return collect($ids)->map(fn ($id) => $m[$id] ?? null)->filter()->values();
    }
}
