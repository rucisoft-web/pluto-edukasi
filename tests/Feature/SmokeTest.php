<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Semua endpoint GET JSON tanpa parameter (dan dengan id=1) tidak boleh menghasilkan galat 500 untuk tiap jenis akun. */
class SmokeTest extends TestCase
{
    public function test_get_endpoints_do_not_error(): void
    {
        $errors = [];
        foreach (['admin@pluto-demo.id', 'disdik@bandungkab.pluto-demo.id', 'gubernur@jabarprov.pluto-demo.id', 'rina.kartika@sdnharapan.sch.id', 'operasional@eo.pluto-demo.id', 'keuangan@pluto-demo.id', 'konten@pluto-demo.id', 'kasudin@jakut.pluto-demo.id', 'gubernur@bengkuluprov.pluto-demo.id', 'pengawas.curup@bengkuluprov.pluto-demo.id', 'dewi@raflesia.eo.pluto-demo.id'] as $email) {
            foreach (Route::getRoutes() as $r) {
                if (! in_array('GET', $r->methods(), true) || ! str_starts_with($r->uri(), 'api/') || str_starts_with($r->uri(), 'api/v1')) {
                    continue;
                }
                $uri = preg_replace('/\{[a-z_]+\??\}/', '1', $r->uri());
                $res = $this->as($email)->getJson('/'.$uri);
                if ($res->getStatusCode() >= 500) {
                    $errors[] = "$email GET /$uri → ".$res->getStatusCode().' '.mb_substr((string) ($res->baseResponse instanceof \Symfony\Component\HttpFoundation\BinaryFileResponse ? "" : ($res->json("message") ?? $res->getContent())), 0, 300);
                }
            }
        }
        $this->assertSame([], $errors, implode("\n", $errors));
    }

    public function test_pages_render(): void
    {
        foreach (['/', '/masuk', '/verifikasi'] as $p) {
            $this->get($p)->assertOk();
        }
        $this->as('admin@pluto-demo.id')->get('/app')->assertOk();
        $this->as('bupati@bandungkab.pluto-demo.id')->get('/pemerintah')->assertOk();
    }
}
