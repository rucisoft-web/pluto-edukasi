<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CmsInquiry;
use App\Models\CmsMedia;
use App\Models\CmsPost;
use App\Models\CmsProduct;
use App\Models\CmsRevision;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** CMS situs publik Pluto Edukasi dan penggantian nama dari Pluto Hub. */
class CmsTest extends TestCase
{
    private const KONTEN = 'konten@pluto-demo.id';

    /** Kembali menjadi pengunjung tanpa login. */
    private function visitor(): static
    {
        $this->app['auth']->forgetGuards();
        return $this;
    }

    public function test_public_site_shows_five_products_and_new_name(): void
    {
        $home = $this->get('/')->assertOk();
        foreach (['Pluto Studio', 'Pluto Kelas', 'Pluto Marketplace', 'Pluto Bimbel', 'Pluto Media (.pluto)', 'PLUTO EDUKASI'] as $t) {
            $home->assertSee($t);
        }
        $home->assertDontSee('Pluto Hub');
        foreach (CmsProduct::pluck('slug') as $slug) {
            $this->get('/produk/'.$slug)->assertOk()->assertSee('Yang bisa dilakukan');
        }
        $this->get('/produk')->assertOk();
        $this->get('/berita')->assertOk()->assertSee('Pluto Studio kini bisa mengirim materi');
        $this->get('/berita?produk=pluto-bimbel')->assertOk()->assertSee('bank soal')->assertDontSee('Pluto Studio kini bisa');
        $this->get('/halaman/tentang')->assertOk()->assertSee('Perangkat');
        $this->get('/kontak?produk=pluto-kelas')->assertOk()->assertSee('value="pluto-kelas" selected', false);
        $this->get('/robots.txt')->assertOk()->assertSee('sitemap.xml');
        $this->get('/media/'.CmsMedia::first()->id.'.jpg')->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get('/media/'.CmsMedia::first()->id.'.png')->assertNotFound();
    }

    public function test_drafts_are_hidden_from_visitors_but_previewable_by_cms_staff(): void
    {
        $this->get('/halaman/kebijakan-privasi')->assertNotFound();
        $this->get('/berita/peluncuran-situs-pluto-edukasi')->assertNotFound();
        $this->as(self::KONTEN)->get('/halaman/kebijakan-privasi')->assertOk()->assertSee('Pratinjau draf');
        $this->as('keuangan@pluto-demo.id')->get('/halaman/kebijakan-privasi')->assertNotFound();

        $sitemap = $this->visitor()->get('/sitemap.xml')->assertOk()->getContent();
        $this->assertStringContainsString('/produk/pluto-studio', $sitemap);
        $this->assertStringNotContainsString('kebijakan-privasi', $sitemap);
        // Draf tidak muncul di menu kaki situs
        $this->get('/')->assertDontSee('/halaman/kebijakan-privasi');
    }

    public function test_markdown_is_rendered_safely(): void
    {
        $html = \App\Services\Cms::render("## Judul\n\n<script>alert(1)</script>\n\n[klik](javascript:alert(1)) [luar](https://contoh.id) <img src=x onerror=alert(1)>");
        $this->assertStringContainsString('<h2>Judul</h2>', $html);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('javascript:', $html);
        $this->assertStringNotContainsString('onerror', $html);
        $this->assertStringContainsString('target="_blank" rel="noopener"', $html);
    }

    public function test_content_role_creates_publishes_and_restores_with_revisions_and_audit(): void
    {
        $r = $this->as(self::KONTEN)->postJson('/api/cms/posts', ['kind' => 'berita', 'title' => 'Uji <b>berita</b>', 'slug' => 'uji-berita', 'body' => 'Versi satu', 'status' => 'draf'])->assertSuccessful();
        $id = $r->json('id');
        $this->visitor()->get('/berita/uji-berita')->assertNotFound();

        $this->as(self::KONTEN)->putJson("/api/cms/posts/$id", ['kind' => 'berita', 'title' => 'Uji <b>berita</b>', 'slug' => 'uji-berita', 'body' => 'Versi dua', 'status' => 'terbit'])->assertSuccessful();
        $page = $this->visitor()->get('/berita/uji-berita')->assertOk()->assertSee('Versi dua');
        $page->assertSee('Uji &lt;b&gt;berita&lt;/b&gt;', false); // judul di-escape
        $this->assertTrue(AuditLog::where('action', 'cms_terbit')->where('entity_type', 'CmsPost')->where('entity_id', (string) $id)->exists());

        $revs = CmsRevision::where('entity_type', 'post')->where('entity_id', $id)->orderBy('id')->get();
        $this->assertCount(2, $revs);
        $this->as(self::KONTEN)->postJson("/api/cms/post/$id/revisions/{$revs[0]->id}/restore")->assertSuccessful();
        $p = CmsPost::find($id);
        $this->assertSame('Versi satu', $p->body);
        $this->assertSame('terbit', $p->status, 'Memulihkan isi tidak mengubah status terbit');
        $this->assertSame(3, CmsRevision::where('entity_type', 'post')->where('entity_id', $id)->count());

        // Slug unik per jenis, validasi format
        $this->as(self::KONTEN)->postJson('/api/cms/posts', ['kind' => 'berita', 'title' => 'Lain', 'slug' => 'uji-berita', 'status' => 'draf'])->assertStatus(422);
        $this->as(self::KONTEN)->postJson('/api/cms/posts', ['kind' => 'berita', 'title' => 'Lain', 'slug' => 'Ada Spasi', 'status' => 'draf'])->assertStatus(422);
        // Tulisan yang terbit tidak bisa langsung dihapus
        $this->as(self::KONTEN)->deleteJson("/api/cms/posts/$id")->assertStatus(422);
    }

    public function test_scheduled_news_appears_only_after_publish_time(): void
    {
        $this->as(self::KONTEN)->postJson('/api/cms/posts', ['kind' => 'berita', 'title' => 'Terjadwal', 'slug' => 'terjadwal', 'body' => 'x', 'status' => 'terbit', 'published_at' => now()->addDay()->toIso8601String()])->assertSuccessful();
        $this->visitor()->get('/berita/terjadwal')->assertNotFound();
        $this->get('/berita')->assertDontSee('Terjadwal');
        $this->travel(2)->days();
        $this->get('/berita/terjadwal')->assertOk();
    }

    public function test_product_editing_and_ordering(): void
    {
        $p = CmsProduct::where('slug', 'pluto-kelas')->first();
        $data = collect($p->toArray())->only(['name', 'slug', 'kind', 'tagline', 'summary', 'body', 'icon', 'color', 'app_url', 'cta_label', 'audiences', 'features', 'faqs', 'hero_media_id', 'gallery', 'sort', 'status'])->all();
        $data['tagline'] = 'Tagline baru dari CMS';
        $data['features'][] = ['icon' => '🆕', 'title' => 'Fitur uji', 'text' => 'Penjelasan'];
        $this->as(self::KONTEN)->putJson('/api/cms/products/'.$p->id, $data)->assertSuccessful();
        $this->get('/produk/pluto-kelas')->assertSee('Tagline baru dari CMS')->assertSee('Fitur uji');

        $this->as(self::KONTEN)->putJson('/api/cms/products/'.$p->id, ['color' => 'merah'] + $data)->assertStatus(422);
        $this->as(self::KONTEN)->putJson('/api/cms/products/'.$p->id, ['app_url' => 'javascript:alert(1)'] + $data)->assertStatus(422);

        $ids = CmsProduct::orderBy('sort')->pluck('id')->reverse()->values()->all();
        $this->as(self::KONTEN)->postJson('/api/cms/products/sort', ['ids' => $ids])->assertOk();
        $this->assertSame($ids, CmsProduct::orderBy('sort')->pluck('id')->all());

        // Tarik dari situs → 404 untuk pengunjung, hilang dari beranda
        $this->as(self::KONTEN)->putJson('/api/cms/products/'.$p->id, ['status' => 'draf'] + $data)->assertSuccessful();
        $this->visitor()->get('/produk/pluto-kelas')->assertNotFound();
        $this->assertTrue(AuditLog::where('action', 'cms_ditarik')->exists());
    }

    public function test_permissions(): void
    {
        $this->as('keuangan@pluto-demo.id')->getJson('/api/cms/products')->assertForbidden();
        $this->as('keuangan@pluto-demo.id')->getJson('/api/cms/inquiries')->assertForbidden();
        // Dukungan: boleh melihat dan menangani pesan, tidak boleh mengubah isi situs
        $this->as('dukungan@pluto-demo.id')->getJson('/api/cms/inquiries')->assertOk();
        $this->as('dukungan@pluto-demo.id')->postJson('/api/cms/posts', ['kind' => 'berita', 'title' => 'x', 'slug' => 'x', 'status' => 'draf'])->assertForbidden();
        $this->as('dukungan@pluto-demo.id')->putJson('/api/cms/site', ['hero_title' => 'x'])->assertForbidden();
        $this->as('rina.kartika@sdnharapan.sch.id')->getJson('/api/cms/products')->assertForbidden();
        $this->as('disdik@bandungkab.pluto-demo.id')->getJson('/api/cms/products')->assertForbidden();
        $this->as('admin@pluto-demo.id')->getJson('/api/cms/products')->assertOk();
    }

    public function test_contact_form_honeypot_and_inbox(): void
    {
        $before = CmsInquiry::count();
        $this->post('/kontak', ['name' => 'Bot', 'email' => 'bot@spam.id', 'message' => 'beli sekarang murah', 'privacy' => 1, 'website' => 'http://spam'])->assertRedirect('/kontak');
        $this->assertSame($before, CmsInquiry::count());

        $this->post('/kontak', ['name' => 'Ibu Sari', 'email' => 'sari@contoh.id', 'message' => 'Halo'])->assertSessionHasErrors(['message', 'privacy']);
        $this->post('/kontak', ['name' => 'Ibu Sari', 'email' => 'Sari@Contoh.id', 'institution' => 'SDN 1', 'role' => 'kepala_sekolah', 'product' => 'pluto-kelas', 'message' => 'Mohon info demo Pluto Kelas.', 'privacy' => 1])
            ->assertRedirect('/kontak')->assertSessionHas('sent');
        $i = CmsInquiry::latest('id')->first();
        $this->assertSame('sari@contoh.id', $i->email);
        $this->assertSame(CmsProduct::where('slug', 'pluto-kelas')->value('id'), $i->product_id);
        $this->assertTrue(\App\Models\InboxNotification::where('user_id', $this->user(self::KONTEN)->id)->where('title', 'like', '%Ibu Sari%')->exists());

        $this->as('dukungan@pluto-demo.id')->putJson('/api/cms/inquiries/'.$i->id, ['status' => 'selesai', 'note' => 'Sudah dibalas'])->assertOk();
        $this->assertSame('selesai', $i->fresh()->status);
        $this->assertSame($this->user('dukungan@pluto-demo.id')->id, $i->fresh()->handled_by);
    }

    public function test_image_upload_is_reencoded_resized_and_guarded(): void
    {
        Storage::fake('local');
        // Gambar lebar dengan EXIF → diperkecil, EXIF hilang
        $img = imagecreatetruecolor(3000, 1500);
        imagefill($img, 0, 0, imagecolorallocate($img, 20, 120, 200));
        $tmp = tempnam(sys_get_temp_dir(), 'img').'.jpg';
        imagejpeg($img, $tmp, 90);
        $res = $this->as(self::KONTEN)->post('/api/cms/media', ['file' => new UploadedFile($tmp, 'foto kelas.jpg', 'image/jpeg', null, true), 'alt' => 'Foto kelas'], ['Accept' => 'application/json'])->assertSuccessful();
        $m = CmsMedia::find($res->json('id'));
        $this->assertSame(2400, $m->width);
        $this->assertSame(1200, $m->height);
        Storage::disk('local')->assertExists($m->disk_path);
        $this->get($m->url)->assertOk();

        // Bukan gambar (skrip berekstensi .jpg) ditolak
        $bad = tempnam(sys_get_temp_dir(), 'bad');
        file_put_contents($bad, "<?php echo 'x';");
        $this->as(self::KONTEN)->post('/api/cms/media', ['file' => new UploadedFile($bad, 'x.jpg', 'image/jpeg', null, true)], ['Accept' => 'application/json'])->assertStatus(422);

        // Gambar yang dipakai tidak bisa dihapus
        $post = CmsPost::where('slug', 'tentang')->first();
        $post->update(['cover_media_id' => $m->id]);
        $this->as(self::KONTEN)->deleteJson('/api/cms/media/'.$m->id)->assertStatus(422);
        $post->update(['cover_media_id' => null]);
        $this->as(self::KONTEN)->deleteJson('/api/cms/media/'.$m->id)->assertOk();
        Storage::disk('local')->assertMissing($m->disk_path);
    }

    public function test_site_texts_editable(): void
    {
        $this->as(self::KONTEN)->putJson('/api/cms/site', ['hero_title' => 'Judul beranda baru', 'whatsapp' => '0812'])->assertStatus(422);
        $this->as(self::KONTEN)->putJson('/api/cms/site', ['hero_title' => 'Judul beranda baru', 'whatsapp' => '6281234567890', 'contact_email' => 'info@rucisoft.id'])->assertOk();
        \App\Support\Settings::flush();
        $this->get('/')->assertSee('Judul beranda baru')->assertSee('wa.me/6281234567890', false);
        $this->get('/kontak')->assertSee('info@rucisoft.id');
    }
}
