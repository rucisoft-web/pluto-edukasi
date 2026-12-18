<?php

namespace Tests\Feature;

use App\Models\Region;
use App\Models\School;
use Tests\TestCase;

/** Data demo pilot Jakarta Utara dan Provinsi Bengkulu: setiap akun pejabat melihat program dan data wilayahnya sendiri. */
class PilotRegionTest extends TestCase
{
    private function regionSchoolIds(string $code): array
    {
        $ids = Region::descendantIds([Region::where('code', $code)->value('id')]);
        return School::whereIn('region_id', $ids)->pluck('id')->all();
    }

    public function test_officials_see_their_own_program_and_region(): void
    {
        $cases = [
            'gubernur@jakartaprov.pluto-demo.id' => ['PGP-JAKUT-2026', '31'],
            'walikota@jakut.pluto-demo.id' => ['PGP-JAKUT-2026', '31.72'],
            'kasudin@jakut.pluto-demo.id' => ['PGP-JAKUT-2026', '31.72'],
            'pengawas.koja@jakut.pluto-demo.id' => ['PGP-JAKUT-2026', '31.72'],
            'kepsek.koja01@jakut.pluto-demo.id' => ['PGP-JAKUT-2026', '31.72'],
            'gubernur@bengkuluprov.pluto-demo.id' => ['PGP-BKL-2026', '17'],
            'kadisdik@bengkuluprov.pluto-demo.id' => ['PGP-BKL-2026', '17'],
            'walikota@kotabengkulu.pluto-demo.id' => ['PGP-BKL-2026', '17.71'],
            'disdik@kotabengkulu.pluto-demo.id' => ['PGP-BKL-2026', '17.71'],
            'pengawas.curup@bengkuluprov.pluto-demo.id' => ['PGP-BKL-2026', '17.02'],
            'kepsek.sma1ratuagung@bengkuluprov.pluto-demo.id' => ['PGP-BKL-2026', '17.71'],
            'bupati@bandungkab.pluto-demo.id' => ['PGP-KBB-2026', '32.04'],
        ];
        foreach ($cases as $email => [$code, $region]) {
            $d = $this->as($email)->getJson('/api/gov/dashboard')->assertOk()->json();
            $this->assertSame($code, $d['program']['code'], $email);
            $this->assertSame([$code], array_column($d['programs'], 'code'), $email);
            $this->assertGreaterThan(0, $d['counts']['schools'], $email);
            $this->assertNotEmpty($d['kpis'], $email);
            $allowed = $this->regionSchoolIds($region);
            $this->as($email)->getJson('/api/gov/maps')->assertOk();
            $s = $this->as($email)->getJson('/api/gov/schools?per_page=200');
            if ($s->status() === 200) {
                $ids = array_column($s->json('data'), 'id');
                $this->assertNotEmpty($ids, $email);
                $this->assertSame([], array_diff($ids, $allowed), "$email melihat sekolah di luar wilayahnya");
            }
        }
        // Pejabat dengan kewenangan agregat memiliki guru aktif di dashboard
        $this->assertGreaterThan(100, $this->as('kasudin@jakut.pluto-demo.id')->getJson('/api/gov/dashboard')->json('counts.teachers'));
        $this->assertGreaterThan(100, $this->as('gubernur@bengkuluprov.pluto-demo.id')->getJson('/api/gov/dashboard')->json('counts.teachers'));
        // Tindak lanjut untuk pengawas
        $this->assertNotEmpty($this->as('pengawas.koja@jakut.pluto-demo.id')->getJson('/api/gov/follow-ups')->assertOk()->json('data'));
        $this->assertNotEmpty($this->as('pengawas.curup@bengkuluprov.pluto-demo.id')->getJson('/api/gov/follow-ups')->assertOk()->json('data'));
    }

    public function test_eo_and_teachers_in_pilot_regions(): void
    {
        foreach (['fikri@bahari.eo.pluto-demo.id', 'dewi@raflesia.eo.pluto-demo.id', 'rio@bumirafflesia.eo.pluto-demo.id'] as $eo) {
            $this->assertNotEmpty($this->as($eo)->getJson('/api/eo/workshops')->assertOk()->json('data'), $eo);
        }
        foreach (['guru-jakut.pluto-demo.id', 'guru-bengkulu.pluto-demo.id'] as $domain) {
            $u = \App\Models\User::where('email', 'like', '%@'.$domain)->whereIn('id', \App\Models\WorkshopParticipant::whereIn('id', \App\Models\Certificate::select('participant_id'))->select('user_id'))->orderBy('id')->first();
            $this->assertNotNull($u, $domain);
            $this->as($u->email)->getJson('/api/teacher/home')->assertOk();
        }
    }
}
