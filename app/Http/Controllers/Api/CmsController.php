<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\CmsInquiry;
use App\Models\CmsMedia;
use App\Models\CmsPost;
use App\Models\CmsProduct;
use App\Models\CmsRevision;
use App\Models\Workshop;
use App\Services\Cms;
use App\Services\WorkshopReport;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** CMS situs publik: produk, berita/halaman, pustaka gambar, pesan masuk, teks situs. */
class CmsController extends Controller
{
    public function __construct(private Cms $cms) {}

    public function overview()
    {
        $this->can('cms.view');
        return [
            'products' => ['terbit' => CmsProduct::where('status', 'terbit')->count(), 'draf' => CmsProduct::where('status', '!=', 'terbit')->count()],
            'posts' => CmsPost::selectRaw('kind, status, count(*) n')->groupBy('kind', 'status')->get(),
            'inquiries' => ['baru' => CmsInquiry::where('status', 'baru')->count(), 'total_30' => CmsInquiry::where('created_at', '>=', now()->subDays(30))->count()],
            'media' => CmsMedia::count(),
            'reports' => ['terbit' => CmsPost::reports()->published()->count(), 'draf' => CmsPost::reports()->where('status', '!=', 'terbit')->count(),
                'menunggu' => Workshop::whereIn('status', ['selesai', 'dievaluasi'])->whereDoesntHave('reports')->count()],
        ];
    }

    // ---------- Produk
    public function products()
    {
        $this->can('cms.view');
        return ['data' => CmsProduct::with('hero', 'editor:id,name')->orderBy('sort')->orderBy('id')->get()
            ->map(fn ($p) => $p->only(['id', 'slug', 'name', 'kind', 'tagline', 'icon', 'color', 'status', 'sort', 'published_at', 'updated_at']) + ['hero' => $p->hero?->url, 'editor' => $p->editor?->name, 'posts' => $p->posts()->count()])];
    }

    public function product(int $id)
    {
        $this->can('cms.view');
        $p = CmsProduct::with('hero')->findOrFail($id);
        return $p->toArray() + ['gallery_media' => $p->galleryMedia(), 'revisions' => $this->cms->revisions($p), 'public_url' => '/produk/'.$p->slug];
    }

    public function saveProduct(Request $r, ?int $id = null)
    {
        $this->can('cms.edit');
        $p = $id ? CmsProduct::findOrFail($id) : new CmsProduct;
        $d = $r->validate([
            'name' => 'required|string|max:120',
            'slug' => ['required', 'string', 'max:80', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('cms_products')->ignore($p->id)],
            'kind' => 'required|in:aplikasi,format',
            'tagline' => 'nullable|string|max:200', 'summary' => 'nullable|string|max:1000', 'body' => 'nullable|string|max:100000',
            'icon' => 'nullable|string|max:16', 'color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'app_url' => 'nullable|url:https,http|max:255', 'cta_label' => 'nullable|string|max:60',
            'audiences' => 'nullable|array|max:12', 'audiences.*' => 'string|max:60',
            'features' => 'nullable|array|max:24', 'features.*.title' => 'required|string|max:100', 'features.*.text' => 'nullable|string|max:400', 'features.*.icon' => 'nullable|string|max:16',
            'faqs' => 'nullable|array|max:30', 'faqs.*.q' => 'required|string|max:250', 'faqs.*.a' => 'required|string|max:2000',
            'hero_media_id' => 'nullable|exists:cms_media,id', 'gallery' => 'nullable|array|max:12', 'gallery.*' => 'integer|exists:cms_media,id',
            'seo_title' => 'nullable|string|max:120', 'seo_description' => 'nullable|string|max:200',
            'sort' => 'nullable|integer|min:0|max:999', 'status' => 'required|in:draf,terbit',
        ], ['slug.regex' => 'Slug hanya huruf kecil, angka, dan tanda hubung.', 'slug.unique' => 'Slug sudah dipakai produk lain.']);
        $d['sort'] = $d['sort'] ?? 0;
        $d['features'] = array_values($d['features'] ?? []);
        $d['faqs'] = array_values($d['faqs'] ?? []);
        $d['gallery'] = array_values(array_map('intval', $d['gallery'] ?? []));
        return $this->cms->save($p, $d, $this->me());
    }

    public function deleteProduct(int $id)
    {
        $this->can('cms.edit');
        $p = CmsProduct::findOrFail($id);
        abort_if($p->status === 'terbit', 422, 'Tarik produk dari situs (ubah ke draf) sebelum menghapus.');
        AuditLog::record('cms_dihapus', $p, $this->cms->fields($p), null, $this->me());
        CmsRevision::where('entity_type', 'produk')->where('entity_id', $p->id)->delete();
        $p->delete();
        return ['ok' => true];
    }

    public function sortProducts(Request $r)
    {
        $this->can('cms.edit');
        $ids = $r->validate(['ids' => 'required|array', 'ids.*' => 'integer'])['ids'];
        foreach ($ids as $i => $id) {
            CmsProduct::where('id', $id)->update(['sort' => ($i + 1) * 10]);
        }
        AuditLog::record('cms_urutan_produk', null, null, ['urutan' => $ids], $this->me());
        return ['ok' => true];
    }

    // ---------- Berita & halaman
    public function posts(Request $r)
    {
        $this->can('cms.view');
        $q = CmsPost::with('product:id,name', 'author:id,name', 'cover', 'workshop:id,code,name')->where('kind', $r->query('kind', 'berita'));
        if ($r->query('jenis') === 'laporan') {
            $q->whereNotNull('workshop_id');
        } elseif ($r->query('jenis') === 'umum') {
            $q->whereNull('workshop_id');
        }
        if ($r->filled('workshop_id')) {
            $q->where('workshop_id', (int) $r->query('workshop_id'));
        }
        if ($r->filled('status')) {
            $q->where('status', $r->query('status'));
        }
        if ($r->filled('q')) {
            $q->where('title', 'like', '%'.$r->query('q').'%');
        }
        return $this->page($q->orderByDesc('published_at')->orderByDesc('id'), $r, fn ($p) => $p->only(['id', 'kind', 'slug', 'title', 'status', 'published_at', 'in_menu', 'updated_at'])
            + ['product' => $p->product?->name, 'author' => $p->author?->name, 'cover' => $p->cover?->url, 'live' => $p->isLive(), 'public_url' => $p->publicUrl(),
                'workshop' => $p->workshop ? ['id' => $p->workshop->id, 'code' => $p->workshop->code, 'name' => $p->workshop->name] : null, 'photos' => $p->galleryCount()]);
    }

    public function post(int $id)
    {
        $this->can('cms.view');
        $p = CmsPost::with('cover', 'workshop')->findOrFail($id);
        return collect($p->toArray())->except('workshop')->all() + ['revisions' => $this->cms->revisions($p), 'public_url' => $p->publicUrl(), 'live' => $p->isLive(),
            'gallery_media' => $p->galleryItems(),
            'workshop' => $p->workshop ? WorkshopReport::summary($p->workshop) + ['stats' => WorkshopReport::stats($p->workshop)] : null];
    }

    public function savePost(Request $r, ?int $id = null)
    {
        $this->can('cms.edit');
        $p = $id ? CmsPost::findOrFail($id) : new CmsPost;
        $kind = $p->exists ? $p->kind : $r->input('kind');
        $d = $r->validate([
            'kind' => ['required', 'in:berita,halaman'],
            'title' => 'required|string|max:200',
            'slug' => ['required', 'string', 'max:120', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('cms_posts')->where('kind', $kind)->ignore($p->id)],
            'excerpt' => 'nullable|string|max:600', 'body' => 'nullable|string|max:200000',
            'cover_media_id' => 'nullable|exists:cms_media,id', 'product_id' => 'nullable|exists:cms_products,id',
            'workshop_id' => 'nullable|exists:workshops,id', 'show_stats' => 'boolean',
            'gallery' => 'nullable|array|max:'.Cms::MAX_GALLERY, 'gallery.*.id' => 'required|integer|distinct|exists:cms_media,id', 'gallery.*.caption' => 'nullable|string|max:300',
            'in_menu' => 'boolean', 'seo_title' => 'nullable|string|max:120', 'seo_description' => 'nullable|string|max:200',
            'status' => 'required|in:draf,terbit', 'published_at' => 'nullable|date',
        ], ['slug.regex' => 'Slug hanya huruf kecil, angka, dan tanda hubung.', 'slug.unique' => 'Slug sudah dipakai.',
            'gallery.max' => 'Galeri maksimal '.Cms::MAX_GALLERY.' foto.', 'gallery.*.id.distinct' => 'Foto yang sama dimasukkan dua kali ke galeri.']);
        $d['kind'] = $kind;
        if ($kind !== 'berita') {
            $d['workshop_id'] = null;
        }
        $d['show_stats'] = ! array_key_exists('show_stats', $d) || (bool) $d['show_stats'];
        $d['gallery'] = array_values(array_map(fn ($g) => ['id' => (int) $g['id'], 'caption' => isset($g['caption']) && trim($g['caption']) !== '' ? trim($g['caption']) : null], $d['gallery'] ?? [])) ?: null;
        $d['in_menu'] = $kind === 'halaman' && ! empty($d['in_menu']);
        if (! empty($d['published_at'])) {
            $d['published_at'] = \Illuminate\Support\Carbon::parse($d['published_at'])->setTimezone(config('app.timezone'));
        }
        return $this->cms->save($p, $d, $this->me());
    }

    public function deletePost(int $id)
    {
        $this->can('cms.edit');
        $p = CmsPost::findOrFail($id);
        abort_if($p->status === 'terbit', 422, 'Tarik tulisan dari situs (ubah ke draf) sebelum menghapus.');
        AuditLog::record('cms_dihapus', $p, $this->cms->fields($p), null, $this->me());
        CmsRevision::where('entity_type', 'post')->where('entity_id', $p->id)->delete();
        $p->delete();
        return ['ok' => true];
    }

    public function restore(string $type, int $id, int $rev)
    {
        $this->can('cms.edit');
        $m = $type === 'produk' ? CmsProduct::findOrFail($id) : CmsPost::findOrFail($id);
        return $this->cms->restore($m, CmsRevision::findOrFail($rev), $this->me());
    }

    public function preview(Request $r)
    {
        $this->can('cms.view');
        return ['html' => Cms::render($r->validate(['body' => 'nullable|string|max:200000'])['body'] ?? '')];
    }

    // ---------- Laporan workshop
    /** Workshop untuk dipilih sebagai sumber laporan (yang sudah/sedang berjalan lebih dulu). */
    public function workshops(Request $r)
    {
        $this->can('cms.view');
        $q = Workshop::with('region:id,name')->withCount('reports');
        if ($r->filled('q')) {
            $s = '%'.$r->query('q').'%';
            $q->where(fn ($x) => $x->where('name', 'like', $s)->orWhere('code', 'like', $s)->orWhere('venue_name', 'like', $s));
        }
        if ($r->boolean('reportable')) {
            $q->whereIn('status', WorkshopReport::REPORTABLE);
        }
        return ['data' => $q->orderByRaw("CASE WHEN status IN ('selesai','dievaluasi','berlangsung') THEN 0 ELSE 1 END")->orderByDesc('start_at')->limit(200)->get()
            ->map(fn ($w) => ['id' => $w->id, 'code' => $w->code, 'name' => $w->name, 'status' => $w->status, 'start_at' => $w->start_at, 'region' => $w->region?->name, 'reports' => $w->reports_count])];
    }

    /** Ringkasan, angka capaian, dan kerangka tulisan untuk laporan baru. */
    public function workshopDraft(int $id)
    {
        $this->can('cms.view');
        $w = Workshop::findOrFail($id);
        return ['workshop' => WorkshopReport::summary($w) + ['stats' => WorkshopReport::stats($w)], 'draft' => WorkshopReport::draft($w),
            'reports' => WorkshopReport::postsFor($w)];
    }

    // ---------- Pustaka gambar
    public function media(Request $r)
    {
        $this->can('cms.view');
        $q = CmsMedia::query();
        if ($r->filled('q')) {
            $q->where(fn ($x) => $x->where('original_name', 'like', '%'.$r->query('q').'%')->orWhere('alt', 'like', '%'.$r->query('q').'%'));
        }
        return $this->page($q->orderByDesc('id'), $r, fn ($m) => $m->toArray(), 48);
    }

    public function upload(Request $r)
    {
        $this->can('cms.edit');
        $d = $r->validate(['file' => 'required|file|max:'.Cms::MAX_UPLOAD_KB, 'alt' => 'nullable|string|max:250'], ['file.max' => 'Ukuran gambar maksimal 8 MB.']);
        return $this->cms->upload($d['file'], $d['alt'] ?? null, $this->me());
    }

    public function updateMedia(Request $r, int $id)
    {
        $this->can('cms.edit');
        $m = CmsMedia::findOrFail($id);
        $m->update($r->validate(['alt' => 'nullable|string|max:250']));
        return $m;
    }

    public function mediaUsage(int $id)
    {
        $this->can('cms.view');
        return ['usage' => $this->cms->usage(CmsMedia::findOrFail($id))];
    }

    public function deleteMedia(int $id)
    {
        $this->can('cms.edit');
        $this->cms->deleteMedia(CmsMedia::findOrFail($id), $this->me());
        return ['ok' => true];
    }

    // ---------- Pesan masuk dari formulir kontak
    public function inquiries(Request $r)
    {
        $this->can('cms.inquiry');
        $q = CmsInquiry::with('product:id,name', 'handler:id,name');
        if ($r->filled('status')) {
            $q->where('status', $r->query('status'));
        }
        if ($r->filled('q')) {
            $s = '%'.$r->query('q').'%';
            $q->where(fn ($x) => $x->where('name', 'like', $s)->orWhere('email', 'like', $s)->orWhere('institution', 'like', $s));
        }
        $counts = CmsInquiry::selectRaw('status, count(*) n')->groupBy('status')->pluck('n', 'status');
        return $this->page($q->orderByDesc('id'), $r, fn ($i) => array_merge($i->toArray(), ['product' => $i->product?->name, 'handler' => $i->handler?->name])) + ['counts' => $counts];
    }

    public function updateInquiry(Request $r, int $id)
    {
        $this->can('cms.inquiry');
        $i = CmsInquiry::findOrFail($id);
        $d = $r->validate(['status' => 'required|in:baru,diproses,selesai,spam', 'note' => 'nullable|string|max:2000']);
        $before = $i->only(['status', 'note']);
        $i->update($d + ['handled_by' => $this->me()->id, 'handled_at' => now()]);
        AuditLog::record('cms_pesan_ditangani', $i, $before, $d, $this->me());
        return $i;
    }

    // ---------- Teks situs
    public function site()
    {
        $this->can('cms.view');
        return Settings::get('site');
    }

    public function saveSite(Request $r)
    {
        $this->can('cms.edit');
        $d = $r->validate([
            'hero_eyebrow' => 'nullable|string|max:120', 'hero_title' => 'required|string|max:160', 'hero_text' => 'nullable|string|max:600',
            'contact_email' => 'nullable|email|max:150', 'contact_phone' => 'nullable|string|max:40', 'whatsapp' => ['nullable', 'regex:/^62[0-9]{8,13}$/'],
            'address' => 'nullable|string|max:300', 'company' => 'nullable|string|max:150',
            'gov_title' => 'nullable|string|max:120', 'gov_text' => 'nullable|string|max:400',
        ], ['whatsapp.regex' => 'Nomor WhatsApp ditulis dengan awalan 62, tanpa spasi (contoh 6281234567890).']);
        $before = Settings::get('site');
        Settings::put('site', $d, $this->me()->id);
        AuditLog::record('pengaturan', ['Setting', 'site'], $before, $d, $this->me());
        return Settings::get('site');
    }
}
