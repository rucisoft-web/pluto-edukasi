<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\CmsMedia;
use App\Models\CmsPost;
use App\Models\CmsProduct;
use App\Models\CmsRevision;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** CMS situs publik: render Markdown aman, pustaka gambar, revisi, terbit/tarik. */
class Cms
{
    public const MAX_UPLOAD_KB = 8192;
    public const MAX_WIDTH = 2400;
    public const KEEP_REVISIONS = 30;
    public const MAX_GALLERY = 60;

    /** Markdown → HTML. HTML mentah dibuang, tautan javascript: ditolak (aman untuk konten dari editor). */
    public static function render(?string $md): string
    {
        if (! $md) {
            return '';
        }
        $html = Str::markdown($md, ['html_input' => 'strip', 'allow_unsafe_links' => false, 'max_nesting_level' => 20]);
        // Tautan keluar dibuka di tab baru dengan rel aman
        return preg_replace_callback('#<a href="(https?://[^"]+)"#', function ($m) {
            $host = parse_url($m[1], PHP_URL_HOST);
            $own = parse_url(config('app.url'), PHP_URL_HOST);
            return $host && $host !== $own ? '<a href="'.$m[1].'" target="_blank" rel="noopener"' : $m[0];
        }, $html);
    }

    public static function slug(string $text): string
    {
        return Str::limit(Str::slug($text), 80, '') ?: 'halaman';
    }

    /** Unggah gambar: diproses ulang dengan GD (membuang EXIF/GPS dan muatan tersembunyi), diperkecil bila terlalu lebar. */
    public function upload(UploadedFile $file, ?string $alt, User $by): CmsMedia
    {
        $info = @getimagesize($file->getRealPath());
        $types = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp', IMAGETYPE_GIF => 'gif'];
        if (! $info || ! isset($types[$info[2]])) {
            throw ValidationException::withMessages(['file' => 'Berkas harus gambar JPG, PNG, WebP, atau GIF.']);
        }
        [$w, $h, $type] = $info;
        if ($w * $h > 40_000_000) {
            throw ValidationException::withMessages(['file' => 'Resolusi gambar terlalu besar (maksimal 40 megapiksel).']);
        }
        $ext = $types[$type];
        $src = match ($type) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($file->getRealPath()),
            IMAGETYPE_PNG => @imagecreatefrompng($file->getRealPath()),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($file->getRealPath()) : false,
            IMAGETYPE_GIF => @imagecreatefromgif($file->getRealPath()),
        };
        if (! $src) {
            throw ValidationException::withMessages(['file' => 'Gambar tidak dapat dibaca.']);
        }
        if ($w > self::MAX_WIDTH) {
            $nh = (int) round($h * self::MAX_WIDTH / $w);
            $dst = imagecreatetruecolor(self::MAX_WIDTH, $nh);
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            imagecopyresampled($dst, $src, 0, 0, 0, 0, self::MAX_WIDTH, $nh, $w, $h);
            imagedestroy($src);
            $src = $dst;
            [$w, $h] = [self::MAX_WIDTH, $nh];
        } elseif ($type !== IMAGETYPE_JPEG) {
            imagealphablending($src, false);
            imagesavealpha($src, true);
        }
        if ($ext === 'webp' && ! function_exists('imagewebp')) {
            $ext = 'png';
        }
        $path = 'cms/'.now()->format('Y/m').'/'.Str::lower(Str::random(20)).'.'.$ext;
        $tmp = tempnam(sys_get_temp_dir(), 'cms');
        match ($ext) {
            'jpg' => imagejpeg($src, $tmp, 85),
            'png' => imagepng($src, $tmp, 7),
            'webp' => imagewebp($src, $tmp, 85),
            'gif' => imagegif($src, $tmp),
        };
        imagedestroy($src);
        Storage::disk('local')->put($path, file_get_contents($tmp));
        $size = filesize($tmp);
        @unlink($tmp);

        $m = CmsMedia::create(['disk_path' => $path, 'original_name' => Str::limit($file->getClientOriginalName(), 190, ''), 'mime' => 'image/'.($ext === 'jpg' ? 'jpeg' : $ext),
            'size' => $size, 'width' => $w, 'height' => $h, 'alt' => $alt, 'uploaded_by' => $by->id]);
        AuditLog::record('cms_media_unggah', $m, null, ['nama' => $m->original_name, 'ukuran' => $size], $by);
        return $m;
    }

    /** Di mana saja gambar dipakai (sampul, hero, galeri, isi Markdown). */
    public function usage(CmsMedia $m): array
    {
        $url = '/media/'.$m->id.'.';
        $out = [];
        foreach (CmsProduct::all() as $p) {
            if ($p->hero_media_id === $m->id || in_array($m->id, (array) $p->gallery) || str_contains((string) $p->body, $url)) {
                $out[] = 'Produk: '.$p->name;
            }
        }
        foreach (CmsPost::where('cover_media_id', $m->id)->orWhere('body', 'like', '%'.$url.'%')->orWhereNotNull('gallery')->get() as $p) {
            if ($p->cover_media_id === $m->id || str_contains((string) $p->body, $url) || in_array($m->id, $p->galleryIds(), true)) {
                $out[] = ($p->kind === 'halaman' ? 'Halaman: ' : ($p->isReport() ? 'Laporan workshop: ' : 'Berita: ')).$p->title;
            }
        }
        return $out;
    }

    public function deleteMedia(CmsMedia $m, User $by): void
    {
        if ($used = $this->usage($m)) {
            throw ValidationException::withMessages(['media' => 'Gambar masih dipakai di '.implode(', ', $used).'.']);
        }
        Storage::disk('local')->delete($m->disk_path);
        AuditLog::record('cms_media_hapus', $m, ['nama' => $m->original_name], null, $by);
        $m->delete();
    }

    /** Simpan dengan revisi. $data sudah tervalidasi. */
    public function save(CmsProduct|CmsPost $model, array $data, User $by, ?string $note = null)
    {
        return DB::transaction(function () use ($model, $data, $by, $note) {
            $was = $model->exists ? $this->fields($model) : null;
            $wasLive = $model->exists && $model->status === 'terbit';
            $model->fill($data);
            if ($model->status === 'terbit' && ! $model->published_at) {
                $model->published_at = now();
            }
            $model->updated_by = $by->id;
            if ($model instanceof CmsPost && ! $model->exists) {
                $model->author_id = $by->id;
            }
            $model->save();
            $now = $this->fields($model);
            if ($was !== $now) {
                CmsRevision::create(['entity_type' => $this->type($model), 'entity_id' => $model->id, 'snapshot' => $now, 'note' => $note ?: ($was ? 'Disimpan' : 'Dibuat'), 'user_id' => $by->id, 'created_at' => now()]);
                $this->prune($model);
            }
            $label = $model instanceof CmsProduct ? $model->name : $model->title;
            if (! $wasLive && $model->status === 'terbit') {
                AuditLog::record('cms_terbit', $model, ['status' => $was['status'] ?? null], ['status' => 'terbit', 'judul' => $label], $by);
            } elseif ($wasLive && $model->status !== 'terbit') {
                AuditLog::record('cms_ditarik', $model, ['status' => 'terbit'], ['status' => $model->status, 'judul' => $label], $by);
            } else {
                AuditLog::record($was ? 'cms_diubah' : 'cms_dibuat', $model, null, ['judul' => $label, 'status' => $model->status], $by);
            }
            return $model;
        });
    }

    public function restore(CmsProduct|CmsPost $model, CmsRevision $rev, User $by)
    {
        abort_unless($rev->entity_type === $this->type($model) && $rev->entity_id === $model->id, 404);
        $snap = collect($rev->snapshot)->except(['id', 'status', 'published_at'])->all();
        // Slug lama mungkin sudah dipakai entri lain
        $q = $model instanceof CmsProduct ? CmsProduct::query() : CmsPost::where('kind', $model->kind);
        if (isset($snap['slug']) && $q->where('slug', $snap['slug'])->where('id', '!=', $model->id)->exists()) {
            unset($snap['slug']);
        }
        return $this->save($model, $snap, $by, 'Dipulihkan dari revisi '.$rev->created_at->format('d/m/Y H:i'));
    }

    public function revisions(CmsProduct|CmsPost $model)
    {
        return CmsRevision::with('user:id,name')->where('entity_type', $this->type($model))->where('entity_id', $model->id)->orderByDesc('id')->limit(self::KEEP_REVISIONS)->get()
            ->map(fn ($r) => ['id' => $r->id, 'note' => $r->note, 'user' => $r->user?->name, 'created_at' => $r->created_at, 'title' => $r->snapshot['name'] ?? $r->snapshot['title'] ?? '', 'status' => $r->snapshot['status'] ?? null]);
    }

    public function fields(CmsProduct|CmsPost $m): array
    {
        $keys = $m instanceof CmsProduct
            ? ['slug', 'name', 'kind', 'tagline', 'summary', 'body', 'icon', 'color', 'app_url', 'cta_label', 'audiences', 'features', 'faqs', 'hero_media_id', 'gallery', 'seo_title', 'seo_description', 'sort', 'status']
            : ['kind', 'slug', 'title', 'excerpt', 'body', 'cover_media_id', 'gallery', 'product_id', 'workshop_id', 'show_stats', 'in_menu', 'seo_title', 'seo_description', 'status', 'published_at'];
        $out = [];
        foreach ($keys as $k) {
            $v = $m->getAttribute($k);
            $out[$k] = $v instanceof \DateTimeInterface ? $v->format('c') : $v;
        }
        return $out;
    }

    private function type($m): string { return $m instanceof CmsProduct ? 'produk' : 'post'; }

    private function prune($m): void
    {
        $keep = CmsRevision::where('entity_type', $this->type($m))->where('entity_id', $m->id)->orderByDesc('id')->limit(self::KEEP_REVISIONS)->pluck('id');
        CmsRevision::where('entity_type', $this->type($m))->where('entity_id', $m->id)->whereNotIn('id', $keep)->delete();
    }
}
