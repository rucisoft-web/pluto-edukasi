<?php

namespace Tests\Feature;

use App\Models\CmsMedia;
use App\Models\CmsPost;
use App\Models\Workshop;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** v1.2 — Laporan kegiatan workshop dan galeri foto berita. */
class WorkshopReportTest extends TestCase
{
    private const KONTEN = 'konten@pluto-demo.id';

    private function visitor(): static
    {
        $this->app['auth']->forgetGuards();
        return $this;
    }

    public function test_demo_data_has_reports_with_photos(): void
    {
        $reports = CmsPost::reports()->published()->get();
        $this->assertGreaterThanOrEqual(12, $reports->count());
        foreach ($reports as $r) {
            $this->assertGreaterThanOrEqual(6, $r->galleryCount());
            $this->assertNotNull($r->cover_media_id);
            $this->assertCount($r->galleryCount(), $r->galleryItems());
            $this->assertNotEmpty($r->galleryItems()->first()['caption']);
        }
        // Ada draf, laporan terjadwal, workshop yang belum dilaporkan, dan berita umum bergaleri
        $this->assertTrue(CmsPost::reports()->where('status', 'draf')->exists());
        $this->assertTrue(CmsPost::reports()->where('status', 'terbit')->where('published_at', '>', now())->exists());
        $this->assertTrue(Workshop::whereIn('status', ['selesai', 'dievaluasi'])->whereDoesntHave('reports')->exists());
        $this->assertTrue(CmsPost::where('kind', 'berita')->whereNull('workshop_id')->whereNotNull('gallery')->exists());
        // Seeder aman dijalankan ulang
        $n = CmsPost::count(); $m = CmsMedia::count();
        $this->artisan('db:seed', ['--class' => 'LaporanWorkshopDemoSeeder', '--force' => true])->assertSuccessful();
        $this->assertSame($n, CmsPost::count());
        $this->assertSame($m, CmsMedia::count());
    }

    public function test_public_report_pages(): void
    {
        $r = CmsPost::reports()->published()->with('workshop')->orderByDesc('published_at')->first();
        $list = $this->get('/kegiatan')->assertOk()->assertSee('Laporan kegiatan')->assertSee($r->title)->assertSee('foto');
        $list->assertDontSee('Angkatan 9 · Kec. Cilengkrang'); // draf
        $this->get('/')->assertOk()->assertSee('Dari ruang workshop')->assertSee('/kegiatan', false);
        $this->get('/berita?jenis=laporan')->assertRedirect('/kegiatan');
        $this->get('/berita')->assertOk()->assertSee('Laporan kegiatan');

        $page = $this->get('/berita/'.$r->slug)->assertOk();
        $page->assertSee('Foto kegiatan')->assertSee('guru hadir')->assertSee($r->workshop->venue_name)->assertSee('data-gallery', false)->assertSee('id="lbox"', false);
        $first = $r->galleryItems()->first();
        $page->assertSee($first['url'], false)->assertSee($first['caption']);

        // Angka capaian bisa disembunyikan
        $r->update(['show_stats' => false]);
        $this->get('/berita/'.$r->slug)->assertOk()->assertDontSee('guru hadir')->assertSee('Foto kegiatan');

        // Saring per wilayah
        $jku = \App\Models\Region::where('name', 'like', '%Jakarta Utara%')->whereIn('type', ['kota', 'kabupaten'])->first();
        if ($jku) {
            $this->get('/kegiatan?wilayah='.$jku->code)->assertOk()->assertSee('Kec. Penjaringan')->assertDontSee('Kec. Soreang');
        }
        $this->assertStringContainsString('/kegiatan', $this->get('/sitemap.xml')->getContent());

        // Berita umum dengan galeri
        $this->get('/berita/temu-guru-penggerak-pluto-2026')->assertOk()->assertSee('Galeri foto')->assertDontSee('guru hadir');
    }

    public function test_content_role_creates_report_with_bulk_uploaded_gallery(): void
    {
        Storage::fake('local');
        $w = Workshop::where('code', 'KBB26-08')->firstOrFail();
        $this->as(self::KONTEN);

        // Kerangka laporan dari data workshop
        $d = $this->getJson('/api/cms/workshops/'.$w->id.'/draft')->assertOk();
        $this->assertStringContainsString('Laporan '.$w->name, $d->json('draft.title'));
        $this->assertSame(49, $d->json('workshop.stats.peserta'));
        $this->assertStringContainsString('## Rangkaian sesi', $d->json('draft.body'));
        $this->getJson('/api/cms/workshops?reportable=1')->assertOk()->assertJsonFragment(['code' => 'KBB26-08', 'reports' => 0]);

        // Unggah beberapa foto berurutan (seperti unggah banyak sekaligus di CMS)
        $ids = [];
        foreach (range(1, 3) as $i) {
            $img = imagecreatetruecolor(1200, 800);
            imagefill($img, 0, 0, imagecolorallocate($img, 30 * $i, 120, 200));
            $tmp = tempnam(sys_get_temp_dir(), 'img').'.jpg';
            imagejpeg($img, $tmp, 85);
            $ids[] = $this->post('/api/cms/media', ['file' => new UploadedFile($tmp, "kegiatan-$i.jpg", 'image/jpeg', null, true)], ['Accept' => 'application/json'])->assertSuccessful()->json('id');
        }
        $body = $d->json('draft') + ['kind' => 'berita', 'status' => 'terbit', 'cover_media_id' => $ids[2],
            'gallery' => [['id' => $ids[1], 'caption' => '  Praktik IFP  '], ['id' => $ids[0], 'caption' => ''], ['id' => $ids[2], 'caption' => 'Foto bersama']]];

        // Validasi galeri: foto ganda dan gambar tak dikenal ditolak
        $this->postJson('/api/cms/posts', array_merge($body, ['gallery' => [['id' => $ids[0]], ['id' => $ids[0]]]]))->assertStatus(422);
        $this->postJson('/api/cms/posts', array_merge($body, ['gallery' => [['id' => 999999]]]))->assertStatus(422);

        $id = $this->postJson('/api/cms/posts', $body)->assertSuccessful()->json('id');
        $p = CmsPost::find($id);
        $this->assertSame($w->id, $p->workshop_id);
        $this->assertSame([['id' => $ids[1], 'caption' => 'Praktik IFP'], ['id' => $ids[0], 'caption' => null], ['id' => $ids[2], 'caption' => 'Foto bersama']], $p->gallery);
        $this->assertTrue($p->isReport());

        $show = $this->getJson('/api/cms/posts/'.$id)->assertOk();
        $this->assertSame([$ids[1], $ids[0], $ids[2]], array_column($show->json('gallery_media'), 'id'));
        $this->assertSame('KBB26-08', $show->json('workshop.code'));
        $this->getJson('/api/cms/posts?kind=berita&jenis=laporan')->assertOk()->assertJsonFragment(['id' => $id, 'photos' => 3]);
        $this->assertNotContains($id, array_column($this->getJson('/api/cms/posts?kind=berita&jenis=umum&per_page=100')->json('data'), 'id'));
        $this->getJson('/api/workshops/'.$w->id)->assertOk()->assertJsonFragment(['id' => $id, 'photos' => 3]);

        // Gambar di galeri tidak bisa dihapus dari pustaka; keluarkan dulu dari galeri
        $this->getJson('/api/cms/media/'.$ids[0].'/usage')->assertJsonFragment(['usage' => ['Laporan workshop: '.$p->title]]);
        $this->deleteJson('/api/cms/media/'.$ids[0])->assertStatus(422);

        // Revisi menyimpan galeri; pulihkan mengembalikan urutan lama
        $this->putJson('/api/cms/posts/'.$id, array_merge($body, ['gallery' => [['id' => $ids[2], 'caption' => 'Foto bersama']]]))->assertOk();
        $this->assertCount(1, CmsPost::find($id)->gallery);
        $this->deleteJson('/api/cms/media/'.$ids[0])->assertOk();
        $rev = \App\Models\CmsRevision::where('entity_type', 'post')->where('entity_id', $id)->orderBy('id')->first();
        $this->postJson("/api/cms/post/$id/revisions/{$rev->id}/restore")->assertOk();
        // Foto yang sudah dihapus dari pustaka dilewati saat ditampilkan
        $this->assertCount(2, CmsPost::find($id)->galleryItems());

        $this->visitor()->get('/berita/'.$p->slug)->assertOk()->assertSee('Praktik IFP')->assertSee('Foto kegiatan');
    }

    public function test_general_news_gallery_and_permissions(): void
    {
        $m = CmsMedia::first();
        $res = $this->as(self::KONTEN)->postJson('/api/cms/posts', ['kind' => 'berita', 'title' => 'Kunjungan sekolah', 'slug' => 'kunjungan-sekolah', 'status' => 'terbit',
            'gallery' => [['id' => $m->id, 'caption' => 'Murid mencoba kuis']]])->assertSuccessful();
        $p = CmsPost::find($res->json('id'));
        $this->assertFalse($p->isReport());
        $this->visitor()->get('/berita/kunjungan-sekolah')->assertOk()->assertSee('Galeri foto')->assertSee('Murid mencoba kuis');
        $this->get('/kegiatan')->assertDontSee('Kunjungan sekolah');

        // Halaman informasi tidak bisa dikaitkan ke workshop
        $h = $this->as(self::KONTEN)->postJson('/api/cms/posts', ['kind' => 'halaman', 'title' => 'Info', 'slug' => 'info', 'status' => 'draf', 'workshop_id' => Workshop::first()->id])->assertSuccessful();
        $this->assertNull(CmsPost::find($h->json('id'))->workshop_id);

        // Hanya peran CMS; dukungan bisa melihat, tidak bisa menulis
        $this->as('keuangan@pluto-demo.id')->getJson('/api/cms/workshops')->assertForbidden();
        $this->as('dukungan@pluto-demo.id')->getJson('/api/cms/workshops')->assertOk();
        $this->as('dukungan@pluto-demo.id')->postJson('/api/cms/posts', ['kind' => 'berita', 'title' => 'x', 'slug' => 'x', 'status' => 'draf'])->assertForbidden();
        // Detail workshop: daftar laporan hanya untuk peran CMS
        $w = Workshop::where('code', 'KBB26-01')->first();
        $this->as(self::KONTEN)->getJson('/api/workshops/'.$w->id)->assertOk()->assertJsonCount(1, 'reports');
        $this->as('program@pluto-demo.id')->getJson('/api/workshops/'.$w->id)->assertOk()->assertJsonPath('reports', null);
    }
}
