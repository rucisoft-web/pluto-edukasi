<?php

namespace App\Http\Controllers;

use App\Models\CmsInquiry;
use App\Models\CmsMedia;
use App\Models\CmsPost;
use App\Models\CmsProduct;
use App\Models\User;
use App\Services\Notifier;
use App\Services\WorkshopReport;
use App\Support\Perm;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

/** Situs publik Pluto Edukasi yang isinya dikelola lewat CMS. */
class SiteController extends Controller
{
    /** Staf CMS boleh melihat draf (pratinjau) — pengunjung lain mendapat 404. */
    private function canPreview(): bool
    {
        return Perm::can(Auth::user(), 'cms.view');
    }

    public function home()
    {
        return view('site.home', [
            'site' => Settings::get('site'),
            'products' => CmsProduct::with('hero')->published()->orderBy('sort')->orderBy('id')->get(),
            'news' => CmsPost::with('cover', 'product:id,name,slug,color,icon')->where('kind', 'berita')->whereNull('workshop_id')->published()->orderByDesc('published_at')->limit(3)->get(),
            'reports' => CmsPost::with('cover', 'workshop.region.parent')->reports()->published()->orderByDesc('published_at')->limit(3)->get(),
            'stats' => [
                'sekolah' => \App\Models\School::count(),
                'guru' => \App\Models\WorkshopParticipant::whereIn('status', ['confirmed', 'attended', 'completed'])->distinct()->count('user_id'),
                'workshop' => \App\Models\Workshop::where('status', '!=', 'batal')->count(),
                'sertifikat' => \App\Models\Certificate::whereNull('revoked_at')->count(),
            ],
        ]);
    }

    public function products()
    {
        return view('site.products', ['site' => Settings::get('site'), 'products' => CmsProduct::with('hero')->published()->orderBy('sort')->orderBy('id')->get()]);
    }

    public function product(string $slug)
    {
        $p = CmsProduct::with('hero')->where('slug', $slug)->firstOrFail();
        $draft = ! $p->isLive();
        abort_if($draft && ! $this->canPreview(), 404);
        return view('site.product', [
            'p' => $p, 'draft' => $draft, 'site' => Settings::get('site'),
            'gallery' => $p->galleryMedia(),
            'news' => CmsPost::with('cover', 'product:id,name,slug,color,icon')->where('kind', 'berita')->where('product_id', $p->id)->published()->orderByDesc('published_at')->limit(3)->get(),
            'others' => CmsProduct::published()->where('id', '!=', $p->id)->orderBy('sort')->get(['id', 'slug', 'name', 'icon', 'color', 'tagline']),
        ]);
    }

    public function news(Request $r)
    {
        if ($r->query('jenis') === 'laporan') {
            return redirect('/kegiatan', 301);
        }
        $q = CmsPost::with('cover', 'product:id,name,slug,color,icon', 'workshop:id')->where('kind', 'berita')->published();
        $product = null;
        if ($r->filled('produk')) {
            $product = CmsProduct::published()->where('slug', $r->query('produk'))->first();
            $q->where('product_id', $product?->id ?? 0);
        }
        return view('site.news', ['posts' => $q->orderByDesc('published_at')->paginate(9)->withQueryString(), 'product' => $product,
            'products' => CmsProduct::published()->orderBy('sort')->get(['id', 'slug', 'name'])]);
    }

    public function article(string $slug)
    {
        $p = CmsPost::with('cover', 'product', 'author:id,name', 'workshop')->where('kind', 'berita')->where('slug', $slug)->firstOrFail();
        $draft = ! $p->isLive();
        abort_if($draft && ! $this->canPreview(), 404);
        $report = $p->isReport() && $p->workshop;
        $more = CmsPost::with('cover', 'product:id,name,slug,color,icon', 'workshop.region.parent', 'workshop.organizer:id,name')->where('kind', 'berita')->published()->where('id', '!=', $p->id)
            ->when($report, fn ($q) => $q->whereNotNull('workshop_id'))->orderByDesc('published_at')->limit(3)->get();
        return view('site.article', ['p' => $p, 'draft' => $draft, 'more' => $more, 'gallery' => $p->galleryItems(),
            'ws' => $report ? WorkshopReport::summary($p->workshop) : null,
            'stats' => $report && $p->show_stats ? WorkshopReport::stats($p->workshop) : null]);
    }

    /** Laporan kegiatan workshop: berita yang terhubung ke data workshop, dengan galeri foto. */
    public function reports(Request $r)
    {
        $q = CmsPost::with('cover', 'workshop.region.parent', 'workshop.program:id,name')->reports()->published();
        // Saring per kabupaten/kota/provinsi penyelenggara (wilayah induk kecamatan workshop)
        $areas = CmsPost::reports()->published()->with('workshop.region.parent.parent')->get()
            ->map(fn ($p) => $p->workshop?->region?->parent)->filter()->unique('id')->sortBy('name')->values();
        $area = null;
        if ($r->filled('wilayah')) {
            $area = $areas->firstWhere('code', $r->query('wilayah'));
            $ids = $area ? \App\Models\Region::descendantIds([$area->id]) : [0];
            $q->whereHas('workshop', fn ($w) => $w->whereIn('region_id', $ids));
        }
        $total = [
            'laporan' => CmsPost::reports()->published()->count(),
            'foto' => CmsPost::reports()->published()->get(['gallery'])->sum(fn ($p) => $p->galleryCount()),
        ];
        return view('site.reports', ['posts' => $q->orderByDesc('published_at')->paginate(9)->withQueryString(), 'areas' => $areas, 'area' => $area, 'total' => $total]);
    }

    public function infoPage(string $slug)
    {
        $p = CmsPost::with('cover')->where('kind', 'halaman')->where('slug', $slug)->firstOrFail();
        $draft = ! $p->isLive();
        abort_if($draft && ! $this->canPreview(), 404);
        return view('site.page', ['p' => $p, 'draft' => $draft]);
    }

    public function contact(Request $r)
    {
        return view('site.contact', ['site' => Settings::get('site'), 'products' => CmsProduct::published()->orderBy('sort')->get(['id', 'slug', 'name']),
            'selected' => $r->query('produk')]);
    }

    public function submitContact(Request $r)
    {
        // Honeypot: bot yang mengisi kolom tersembunyi dianggap terkirim tanpa disimpan
        if ($r->filled('website')) {
            return redirect('/kontak')->with('sent', true);
        }
        $d = $r->validate([
            'name' => 'required|string|max:120', 'email' => 'required|email|max:150', 'phone' => 'nullable|string|max:30',
            'institution' => 'nullable|string|max:150', 'role' => 'nullable|in:guru,kepala_sekolah,dinas,orang_tua,mitra,lainnya',
            'product' => 'nullable|string|max:80', 'message' => 'required|string|min:10|max:3000', 'privacy' => 'accepted',
        ], ['privacy.accepted' => 'Centang persetujuan pemakaian data untuk menghubungi Anda.', 'message.min' => 'Pesan minimal 10 karakter.'], ['name' => 'nama', 'message' => 'pesan']);
        $pid = $d['product'] ? CmsProduct::published()->where('slug', $d['product'])->value('id') : null;
        $i = CmsInquiry::create(['name' => $d['name'], 'email' => strtolower($d['email']), 'phone' => $d['phone'] ?? null, 'institution' => $d['institution'] ?? null,
            'role' => $d['role'] ?? null, 'product_id' => $pid, 'message' => $d['message']]);
        foreach (User::where('kind', 'internal')->where('status', 'aktif')->get() as $u) {
            if (Perm::can($u, 'cms.inquiry') && $u->role !== 'superadmin') {
                Notifier::send($u, 'Pesan baru dari situs: '.$i->name, mb_strimwidth($i->message, 0, 160, '…'), '/app/cms/pesan', 'layanan', false);
            }
        }
        return redirect('/kontak')->with('sent', true);
    }

    /** Gambar CMS. Nama berkas unik per unggahan, jadi aman di-cache lama. */
    public function media(int $id, string $ext)
    {
        $m = CmsMedia::findOrFail($id);
        abort_unless(pathinfo($m->disk_path, PATHINFO_EXTENSION) === $ext, 404);
        abort_unless(Storage::disk('local')->exists($m->disk_path), 404);
        return response()->file(Storage::disk('local')->path($m->disk_path), [
            'Content-Type' => $m->mime, 'Cache-Control' => 'public, max-age=31536000, immutable', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function sitemap()
    {
        $urls = [['/', now()], ['/produk', null], ['/berita', null], ['/kegiatan', null], ['/kontak', null], ['/verifikasi', null]];
        foreach (CmsProduct::published()->get(['slug', 'updated_at']) as $p) {
            $urls[] = ['/produk/'.$p->slug, $p->updated_at];
        }
        foreach (CmsPost::published()->get(['kind', 'slug', 'updated_at']) as $p) {
            $urls[] = [$p->publicUrl(), $p->updated_at];
        }
        $base = rtrim(config('app.url'), '/');
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        foreach ($urls as [$u, $t]) {
            $xml .= '<url><loc>'.e($base.$u).'</loc>'.($t ? '<lastmod>'.$t->toAtomString().'</lastmod>' : '').'</url>';
        }
        return response($xml.'</urlset>', 200, ['Content-Type' => 'application/xml']);
    }
}
