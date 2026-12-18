<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class CmsPost extends Model
{
    use \App\Models\Concerns\LocalDates;
    protected $table = 'cms_posts';
    protected $guarded = [];
    protected $casts = ['in_menu' => 'boolean', 'published_at' => 'datetime', 'gallery' => 'array', 'show_stats' => 'boolean'];

    public function cover() { return $this->belongsTo(CmsMedia::class, 'cover_media_id'); }
    public function product() { return $this->belongsTo(CmsProduct::class, 'product_id'); }
    public function workshop() { return $this->belongsTo(Workshop::class); }
    public function author() { return $this->belongsTo(User::class, 'author_id'); }
    public function editor() { return $this->belongsTo(User::class, 'updated_by'); }

    public function scopePublished($q) { return $q->where('status', 'terbit')->whereNotNull('published_at')->where('published_at', '<=', now()); }

    /** Berita yang menjadi laporan pelaksanaan workshop. */
    public function scopeReports($q) { return $q->where('kind', 'berita')->whereNotNull('workshop_id'); }

    public function isLive(): bool { return $this->status === 'terbit' && $this->published_at && $this->published_at->lte(now()); }

    public function isReport(): bool { return $this->kind === 'berita' && $this->workshop_id !== null; }

    public function publicUrl(): string { return ($this->kind === 'berita' ? '/berita/' : '/halaman/').$this->slug; }

    /** ID gambar galeri sesuai urutan. */
    public function galleryIds(): array
    {
        return array_values(array_filter(array_map(fn ($g) => (int) ($g['id'] ?? 0), (array) $this->gallery)));
    }

    public function galleryCount(): int { return count($this->galleryIds()); }

    /**
     * Foto galeri sesuai urutan, lengkap dengan keterangan. Gambar yang sudah dihapus dari pustaka dilewati.
     * @return Collection<int, array{id:int,url:string,caption:?string,alt:?string,width:?int,height:?int}>
     */
    public function galleryItems(): Collection
    {
        $items = (array) $this->gallery;
        if (! $items) {
            return collect();
        }
        $media = CmsMedia::whereIn('id', $this->galleryIds())->get()->keyBy('id');
        return collect($items)->map(function ($g) use ($media) {
            $m = $media->get((int) ($g['id'] ?? 0));
            return $m ? ['id' => $m->id, 'url' => $m->url, 'caption' => $g['caption'] ?? null, 'alt' => $m->alt, 'width' => $m->width, 'height' => $m->height] : null;
        })->filter()->values();
    }
}
