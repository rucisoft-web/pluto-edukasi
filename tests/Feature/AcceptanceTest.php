<?php

namespace Tests\Feature;

use App\Models\Alert;
use App\Models\ApiToken;
use App\Models\AuditLog;
use App\Models\ContentVersion;
use App\Models\GeocodeRequest;
use App\Models\Invoice;
use App\Models\LearningContent;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\MembershipSeat;
use App\Models\Payment;
use App\Models\PlayerDevice;
use App\Models\Program;
use App\Models\Region;
use App\Models\ReportSnapshot;
use App\Models\Room;
use App\Models\RoomAllocation;
use App\Models\School;
use App\Models\SchoolLocationChange;
use App\Models\User;
use App\Models\UserDailyStatistic;
use App\Models\Workshop;
use App\Models\WorkshopParticipant;
use App\Models\WorkshopSession;
use App\Services\Analytics;
use App\Services\Attendance;
use App\Services\Billing;
use App\Services\Crm;
use App\Services\Geo;
use App\Services\MasterData;
use App\Services\Memberships;
use App\Services\MapData;
use App\Services\Reports;
use App\Services\Scope;
use App\Services\Telemetry;
use App\Services\Workshops;
use App\Support\Totp;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * Uji penerimaan SRS Bab 19 (UAT-01 … UAT-12) terhadap data demo Kab. Bandung.
 * Setiap uji berjalan pada salinan basis data yang bersih.
 */
class AcceptanceTest extends TestCase
{
    private const ADMIN = 'admin@pluto-demo.id';
    private const DISDIK = 'disdik@bandungkab.pluto-demo.id';
    private const GUBERNUR = 'gubernur@jabarprov.pluto-demo.id';

    // ------------------------------------------------------------------ helper

    private function admin(): User { return $this->user(self::ADMIN); }

    /** Harapkan HttpException dengan kode tertentu. */
    private function fails(callable $fn, int $code): string
    {
        try {
            $fn();
        } catch (HttpException $e) {
            $this->assertSame($code, $e->getStatusCode(), 'Kode galat: '.$e->getMessage());
            return $e->getMessage();
        }
        $this->fail("Diharapkan galat HTTP $code, tetapi aksi berhasil.");
    }

    private function kabSchool(int $skip = 0): School
    {
        $kec = Region::where('parent_id', Region::where('code', '32.04')->value('id'))->pluck('id');
        return School::whereIn('region_id', $kec)->where('status', 'terverifikasi')->where('level', 'sd')->orderBy('id')->skip($skip)->firstOrFail();
    }

    private function otherKabSchool(): School
    {
        $kab = Region::where('code', '32.04')->value('id');
        $kec = Region::where('parent_id', $kab)->pluck('id')->push($kab);
        return School::whereNotIn('region_id', $kec)->orderBy('id')->firstOrFail();
    }

    private function teacher(string $tag, ?School $school = null): User
    {
        $u = User::create(['name' => 'Guru Uji '.$tag, 'email' => "uji.$tag@guru.pluto-demo.id", 'kind' => 'guru', 'role' => 'guru', 'status' => 'aktif', 'email_verified_at' => now()]);
        app(MasterData::class)->placeTeacher($u, $school ?? $this->kabSchool(), now()->subYear()->toDateString(), $this->admin());
        return $u;
    }

    private function workshop(string $code, int $capacity, string $status = 'registrasi', int $startInDays = 30, int $days = 3): Workshop
    {
        $start = now()->timezone('Asia/Jakarta')->startOfDay()->addDays($startInDays)->setTime(8, 0);
        return Workshop::create(['program_id' => Program::where('code', 'PGP-KBB-2026')->value('id'), 'code' => $code, 'name' => 'Workshop uji '.$code,
            'venue_name' => 'Hotel Uji Soreang', 'start_at' => $start->copy(), 'end_at' => $start->copy()->addDays($days - 1)->setTime(17, 0),
            'timezone' => 'Asia/Jakarta', 'capacity' => $capacity, 'jp' => 32, 'status' => $status, 'registration_token' => Str::lower(Str::random(24))]);
    }

    private function uuid(): string { return (string) Str::uuid(); }

    // ------------------------------------------------------------------ UAT-01

    public function test_uat01_import_twice_double_registration_and_last_seat_have_no_duplicates(): void
    {
        $ms = app(MasterData::class);
        $kec = Region::where('code', '32.04.01')->value('code') ?? Region::where('type', 'kecamatan')->where('code', 'like', '32.04.%')->value('code');
        $rows = [['npsn', 'nama', 'jenjang', 'status', 'kode_kecamatan', 'alamat'],
            ['20990001', 'SD Uji Impor 1', 'sd', 'negeri', $kec, 'Jl. Uji 1'],
            ['20990002', 'SMP Uji Impor 2', 'smp', 'swasta', $kec, 'Jl. Uji 2']];
        $before = School::count();
        $r1 = $ms->importSchools($rows, true, false, $this->admin());
        $this->assertSame(2, $r1['summary']['baru']);
        $r2 = $ms->importSchools($rows, true, false, $this->admin());
        $this->assertSame(2, $r2['summary']['dilewati'] ?? 0, 'impor kedua tidak boleh membuat baris baru');
        $this->assertSame($before + 2, School::count());
        // NPSN ganda di dalam satu berkas ditolak per baris
        $dup = $ms->importSchools([$rows[0], ['20990003', 'A', 'sd', 'negeri', $kec], ['20990003', 'B', 'sd', 'negeri', $kec]], false, false, $this->admin());
        $this->assertSame('gagal', $dup['rows'][1]['action']);

        // Registrasi ganda → 409, satu baris saja
        $w = $this->workshop('UAT01', 2);
        $ws = app(Workshops::class);
        $a = $this->teacher('a1');
        $ws->register($w, $a, $a->schoolAt());
        $this->fails(fn () => $ws->register($w, $a, $a->schoolAt()), 409);
        $this->assertSame(1, WorkshopParticipant::where('workshop_id', $w->id)->where('user_id', $a->id)->count());
        // Batasan unik DB sebagai pengaman terakhir
        $this->expectsDatabaseUniqueGuard($w->id, $a->id);

        // Kuota terakhir: kapasitas 2, pendaftar ke-3 & ke-4 masuk daftar tunggu berurutan
        $b = $this->teacher('a2', $this->kabSchool(1));
        $c = $this->teacher('a3', $this->kabSchool(2));
        $d = $this->teacher('a4', $this->kabSchool(3));
        foreach ([$b, $c, $d] as $u) {
            $ws->register($w, $u, $u->schoolAt());
        }
        $seated = WorkshopParticipant::where('workshop_id', $w->id)->whereIn('status', Workshops::SEATED)->count();
        $this->assertSame(2, $seated, 'tidak boleh oversubscription');
        $this->assertSame([1, 2], WorkshopParticipant::where('workshop_id', $w->id)->where('status', 'waitlisted')->orderBy('waitlist_no')->pluck('waitlist_no')->all());
        // Registrasi publik via HTTP juga tidak menggandakan akun/peserta
        $this->postJson('/daftar/'.$w->registration_token, ['name' => 'Guru Uji a1', 'email' => $a->email, 'phone' => '0812000000', 'npsn' => $a->schoolAt()->npsn, 'position' => 'Guru kelas', 'grade_subject' => 'Kelas 4', 'privacy' => '1'])->assertStatus(409);
    }

    private function expectsDatabaseUniqueGuard(int $wid, int $uid): void
    {
        try {
            DB::table('workshop_participants')->insert(['workshop_id' => $wid, 'user_id' => $uid, 'status' => 'pending', 'source' => 'uji', 'created_at' => now(), 'updated_at' => now()]);
            $this->fail('Indeks unik (workshop_id, user_id) tidak aktif.');
        } catch (\Illuminate\Database\QueryException) {
            $this->assertTrue(true);
        }
    }

    // ------------------------------------------------------------------ UAT-02

    public function test_uat02_schedule_32_jp_and_25_twin_rooms_for_50_teachers(): void
    {
        $ws = app(Workshops::class);
        $w = $this->workshop('UAT02', 50, 'registrasi', 20, 3);
        $tz = 'Asia/Jakarta';
        $day = fn (int $d, string $t) => Carbon::parse($w->start_at)->timezone($tz)->startOfDay()->addDays($d)->setTimeFromTimeString($t);
        $plan = [[0, '08:00', '12:00', 6], [0, '13:00', '17:00', 6], [1, '08:00', '12:00', 6], [1, '13:00', '17:00', 6], [2, '08:00', '12:00', 4], [2, '13:00', '17:00', 4]];
        foreach ($plan as $i => [$d, $a, $b, $jp]) {
            $ws->saveSession($w, ['title' => 'Sesi '.($i + 1), 'starts_at' => $day($d, $a), 'ends_at' => $day($d, $b), 'jp' => $jp, 'room' => 'Ballroom A'], null, $this->admin());
        }
        $this->assertSame(32, (int) $w->sessions()->sum('jp'));
        // Benturan ruang ditolak (juga lintas workshop di venue yang sama)
        $msg = $this->fails(fn () => $ws->saveSession($w, ['title' => 'Bentrok', 'starts_at' => $day(0, '10:00'), 'ends_at' => $day(0, '11:00'), 'jp' => 1, 'room' => 'Ballroom A'], null, $this->admin()), 422);
        $this->assertStringContainsString('sudah dipakai', $msg);
        $other = $this->workshop('UAT02B', 30, 'registrasi', 20, 3);
        $this->fails(fn () => $ws->saveSession($other, ['title' => 'Venue sama', 'starts_at' => $day(1, '09:00'), 'ends_at' => $day(1, '10:00'), 'jp' => 1, 'room' => 'Ballroom A'], null, $this->admin()), 422);
        // Sesi di luar rentang workshop ditolak
        $this->fails(fn () => $ws->saveSession($w, ['title' => 'Luar', 'starts_at' => $day(5, '08:00'), 'ends_at' => $day(5, '09:00'), 'jp' => 1], null, $this->admin()), 422);

        // 50 guru terkonfirmasi, 25 kamar twin
        $schools = School::where('status', 'terverifikasi')->whereIn('level', ['sd', 'smp'])->whereIn('region_id', Region::where('code', 'like', '32.04.%')->pluck('id'))->get();
        for ($i = 0; $i < 50; $i++) {
            $u = $this->teacher('r'.$i, $schools[$i % $schools->count()]);
            $p = $ws->register($w, $u, $u->schoolAt());
            $this->assertSame('confirmed', $p->status);
        }
        for ($i = 1; $i <= 25; $i++) {
            Room::create(['workshop_id' => $w->id, 'number' => (string) (100 + $i), 'type' => 'twin', 'capacity' => 2]);
        }
        $res = $ws->autoAllocate($w, $this->admin());
        $this->assertSame(['allocated' => 50, 'unallocated' => 0], $res);
        $perRoom = RoomAllocation::whereIn('room_id', $w->rooms()->select('id'))->groupBy('room_id')->select('room_id', DB::raw('COUNT(*) n'))->pluck('n')->all();
        $this->assertCount(25, $perRoom);
        $this->assertSame([2], array_values(array_unique($perRoom)));
        // Kapasitas: peserta ke-51 tidak bisa dimasukkan ke kamar penuh
        $extra = WorkshopParticipant::create(['workshop_id' => $w->id, 'user_id' => $this->teacher('r51')->id, 'status' => 'confirmed', 'source' => 'uji']);
        $room = $w->rooms()->first();
        $from = $w->start_at->timezone($tz)->toDateString();
        $to = $w->end_at->timezone($tz)->toDateString();
        $this->fails(fn () => $ws->allocate($room, $extra, $from, $to, null, null, $this->admin()), 422);
        // Alokasi ganda peserta yang sama ditolak
        $any = RoomAllocation::whereIn('room_id', $w->rooms()->select('id'))->first();
        $this->fails(fn () => $ws->allocate(Room::where('workshop_id', $w->id)->orderByDesc('id')->first(), $any->participant, $from, $to, null, null, $this->admin()), 422);
    }

    // ------------------------------------------------------------------ UAT-03

    public function test_uat03_expired_qr_rejected_and_certificate_only_when_eligible(): void
    {
        $ws = app(Workshops::class);
        $att = app(Attendance::class);
        $w = Workshop::where('status', 'berlangsung')->firstOrFail();
        $session = $w->sessions()->orderBy('starts_at')->firstOrFail();
        $p = $w->participants()->whereIn('status', Workshops::SEATED)->whereDoesntHave('attendances', fn ($q) => $q->where('session_id', $session->id))->first()
            ?? $w->participants()->whereIn('status', Workshops::SEATED)->firstOrFail();
        \App\Models\WorkshopAttendance::where('participant_id', $p->id)->where('session_id', $session->id)->delete();

        // QR kedaluwarsa → 410, tidak ada kehadiran tercatat
        $old = Attendance::token($session, -1)['token'];
        $this->fails(fn () => $att->checkIn($old, $p->user), 410);
        $this->assertFalse(\App\Models\WorkshopAttendance::where('participant_id', $p->id)->where('session_id', $session->id)->exists());
        // QR dipalsukan → 422
        [$pl, $sig] = explode('.', Attendance::token($session)['token']);
        $this->fails(fn () => $att->checkIn($pl.'.AAAA'.substr($sig, 4), $p->user), 422);
        // QR sah → tercatat, scan ulang idempoten
        $tok = Attendance::token($session)['token'];
        $this->assertSame('tercatat', $att->checkIn($tok, $p->user)['status']);
        $this->assertSame('sudah_tercatat', $att->checkIn($tok, $p->user)['status']);
        $this->assertSame(1, \App\Models\WorkshopAttendance::where('participant_id', $p->id)->where('session_id', $session->id)->count());
        // Lewat HTTP: QR kedaluwarsa ditolak
        $this->as($p->user->email)->post('/hadir', ['t' => $old])->assertOk()->assertSee('kedaluwarsa');

        // Sertifikat: peserta workshop yang belum memenuhi syarat ditolak
        $this->assertFalse($att->evaluate($p->fresh())['eligible']);
        $this->fails(fn () => $att->issue($p->fresh(), $this->admin()), 422);
        // Peserta dievaluasi yang memenuhi syarat → sertifikat terbit sekali, dengan nomor seri unik
        $done = Workshop::where('status', 'dievaluasi')->firstOrFail();
        $ok = $done->participants()->whereIn('status', Workshops::SEATED)->get()->first(fn ($x) => $att->evaluate($x)['eligible'] && ! $x->certificate()->exists());
        $bad = $done->participants()->whereIn('status', Workshops::SEATED)->get()->first(fn ($x) => ! $att->evaluate($x)['eligible']);
        $this->assertNotNull($bad, 'data demo memiliki peserta yang tidak lulus');
        $this->fails(fn () => $att->issue($bad, $this->admin()), 422);
        if ($ok) {
            $c = $att->issue($ok, $this->admin());
            $this->assertMatchesRegularExpression('#^PE/#', $c->serial);
            $this->fails(fn () => $att->issue($ok->fresh(), $this->admin()), 409);
        }
        // Verifikasi publik sertifikat
        $cert = \App\Models\Certificate::whereNull('revoked_at')->firstOrFail();
        $this->get('/verifikasi/'.$cert->verify_code)->assertOk()->assertSee($cert->snapshot['name']);
    }

    // ------------------------------------------------------------------ UAT-04

    public function test_uat04_invoice_50x12x100k_partial_payment_webhook_replay_expiry_and_seat_transfer(): void
    {
        config(['hub.payment_webhook_secret' => 'rahasia-uji']);
        $msvc = app(Memberships::class);
        $bill = app(Billing::class);
        $plan = MembershipPlan::where('code', 'individual')->where('active', true)->firstOrFail();
        $school = $this->kabSchool();
        $org = \App\Models\Organization::where('name', 'like', 'Dinas Pendidikan Kabupaten%')->firstOrFail();
        $m = $msvc->create(['plan_id' => $plan->id, 'payer_org_id' => $org->id, 'school_id' => $school->id, 'funding_source' => 'apbd',
            'period_start' => now()->toDateString(), 'months' => 12, 'price' => '100000', 'seat_limit' => 50], $this->admin());
        $inv = $bill->fromMembership($m, $this->admin());
        $this->assertSame('60000000.00', (string) $inv->total, '50 × 12 × Rp100.000 = Rp60.000.000');
        $inv = $bill->issue($inv, $this->admin());
        $this->assertMatchesRegularExpression('#^INV/\d{4}/\d{2}/\d{4}$#', $inv->number);

        // Bayar sebagian 20 juta (transfer manual, diverifikasi)
        $p1 = $bill->record(['external_ref' => 'TRF-UJI-1', 'method' => 'transfer', 'amount' => '20000000', 'paid_at' => now()], $this->user('keuangan@pluto-demo.id'));
        $bill->verifyAndAllocate($p1, [$inv->id => '20000000'], $this->user('keuangan@pluto-demo.id'));
        $inv->refresh();
        $this->assertSame('partially_paid', $inv->status);
        $this->assertSame(4_000_000_000, Billing::balanceCents($inv));
        // Kontrak aktif setelah pembayaran/persetujuan
        $m = $msvc->activate($m->fresh(), $this->admin(), 'SPK UJI');
        $this->assertSame('active', $m->status);

        // Webhook pelunasan: signature salah ditolak, signature sah diproses, kiriman ulang tidak menggandakan
        $body = json_encode(['event_id' => 'evt-uji-1', 'status' => 'paid', 'invoice_number' => $inv->number, 'transaction_id' => 'TX-1', 'amount' => '40000000', 'paid_at' => now()->toIso8601String()]);
        $this->call('POST', '/api/v1/webhooks/payments/midtrans', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_SIGNATURE' => 'salah'], $body)->assertStatus(401);
        $sig = hash_hmac('sha256', $body, 'rahasia-uji');
        $this->call('POST', '/api/v1/webhooks/payments/midtrans', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_SIGNATURE' => $sig], $body)->assertOk()->assertJson(['result' => 'dialokasikan']);
        $this->call('POST', '/api/v1/webhooks/payments/midtrans', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_SIGNATURE' => $sig], $body)->assertOk()->assertJson(['result' => 'duplicate']);
        // event_id berbeda tetapi transaksi sama → tidak dicatat dua kali
        $body2 = str_replace('evt-uji-1', 'evt-uji-2', $body);
        $this->call('POST', '/api/v1/webhooks/payments/midtrans', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_SIGNATURE' => hash_hmac('sha256', $body2, 'rahasia-uji')], $body2)->assertOk()->assertJson(['result' => 'transaksi_sudah_tercatat']);
        $inv->refresh();
        $this->assertSame('paid', $inv->status);
        $this->assertSame(0, Billing::balanceCents($inv));
        $this->assertSame(1, Payment::where('external_ref', 'midtrans:TX-1')->count());
        $this->assertSame('60000000.00', (string) $inv->paid_amount);

        // Seat: alokasi, transfer berlaku efektif, histori tetap
        $a = $this->teacher('s1', $school);
        $b = $this->teacher('s2', $school);
        $seat = $msvc->allocate($m, $a, null, $this->admin());
        $this->assertCount(1, $msvc->activeSeats($a));
        $eff = now()->addDays(10)->toDateString();
        $msvc->transfer($seat, $b, $eff, 'mutasi guru', $this->admin());
        $this->assertCount(1, $msvc->activeSeats($a), 'sebelum tanggal efektif seat lama masih berlaku');
        $this->assertCount(0, $msvc->activeSeats($a, now()->addDays(11)->toDateString()));
        $this->assertCount(1, $msvc->activeSeats($b, now()->addDays(11)->toDateString()));
        $this->assertSame(2, MembershipSeat::where('membership_id', $m->id)->count(), 'histori seat tersimpan');
        // Batas seat tetap konsisten (seat yang ditransfer tidak menambah pemakaian)
        $this->assertSame(1, MembershipSeat::where('membership_id', $m->id)->where('valid_from', '<=', now()->addDays(11)->toDateString())->where('valid_to', '>=', now()->addDays(11)->toDateString())->count());

        // Kedaluwarsa: setelah periode berakhir kontrak → expired dan hak akses hilang
        $this->travelTo(now()->addMonths(12)->addDays(2));
        $this->assertGreaterThanOrEqual(1, $msvc->expireDue());
        $this->assertSame('expired', $m->fresh()->status);
        $this->assertCount(0, $msvc->activeSeats($b));
        $this->assertFalse($msvc->check($b, 'studio'));
        $this->fails(fn () => $msvc->allocate($m->fresh(), $a, null, $this->admin()), 422);
        $this->travelBack();
    }

    // ------------------------------------------------------------------ UAT-05

    public function test_uat05_ambiguous_address_requires_verification_pin_change_audited_and_no_fake_location(): void
    {
        config(['hub.google_maps_server_key' => 'kunci-uji']);
        Http::fake(['maps.googleapis.com/*' => Http::response(['status' => 'OK', 'results' => [
            ['formatted_address' => 'Jl. Pendidikan, Soreang', 'geometry' => ['location' => ['lat' => -7.03, 'lng' => 107.52], 'location_type' => 'GEOMETRIC_CENTER'], 'partial_match' => true, 'place_id' => 'a'],
            ['formatted_address' => 'Jl. Pendidikan, Katapang', 'geometry' => ['location' => ['lat' => -6.99, 'lng' => 107.55], 'location_type' => 'APPROXIMATE'], 'partial_match' => true, 'place_id' => 'b'],
        ]])]);
        $geo = app(Geo::class);
        $s = School::where('location_status', 'none')->firstOrFail();
        $this->assertNull($s->lat);
        $req = $geo->geocode($s, $this->admin());
        $this->assertSame('kandidat', $req->status, 'alamat ambigu → beberapa kandidat, perlu verifikasi manusia');
        $this->assertCount(2, $req->candidates);
        $s->refresh();
        $this->assertSame('pending', $s->location_status);
        $this->assertNull($s->lat, 'kandidat geocoding tidak langsung dipakai sebagai lokasi');

        // Sekolah belum terverifikasi tidak muncul di peta dan tidak diberi titik tengah kecamatan
        $map = (new MapData(Scope::for($this->admin())))->schools(['layer' => 'semua']);
        $this->assertNotContains($s->id, array_column($map['schools'], 'id'));
        $this->assertGreaterThan(0, $map['unmapped']);
        $kecCenter = [$s->region->center_lat, $s->region->center_lng];
        foreach ($map['schools'] as $pt) {
            $this->assertNotSame($kecCenter, [$pt['lat'], $pt['lng']], 'tidak ada titik palsu di pusat kecamatan');
        }

        // Pin dikonfirmasi lalu dipindah: dua catatan perubahan + audit nilai lama/baru
        $geo->setLocation($s, -7.0301, 107.5201, 'kunjungan lapangan', 'Dikonfirmasi operator sekolah', $this->admin());
        $geo->setLocation($s->fresh(), -7.0310, 107.5222, 'koreksi peta', 'Gerbang utama bergeser 200 m', $this->user('program@pluto-demo.id'));
        $log = SchoolLocationChange::where('school_id', $s->id)->orderBy('id')->get();
        $this->assertCount(2, $log);
        $this->assertEquals(-7.0301, (float) $log[1]->old_lat);
        $this->assertEquals(-7.031, (float) $log[1]->new_lat);
        $this->assertSame(2, AuditLog::where('action', 'lokasi_sekolah')->where('entity_id', (string) $s->id)->count());
        $this->fails(fn () => $geo->setLocation($s->fresh(), 10.0, 150.0, 'x', 'koordinat salah sekali', $this->admin()), 422);
        $this->fails(fn () => $geo->setLocation($s->fresh(), -7.0, 107.5, 'x', '', $this->admin()), 422);
        // Lewat API: pemindahan tanpa alasan ditolak
        $this->as(self::ADMIN)->postJson("/api/schools/{$s->id}/location", ['lat' => -7.03, 'lng' => 107.52, 'source' => 'peta'])->assertStatus(422);
        // Tanpa kunci Google: fallback manual, tidak ada lokasi palsu
        config(['hub.google_maps_server_key' => '']);
        $s2 = School::where('location_status', 'none')->where('id', '!=', $s->id)->first();
        if ($s2) {
            $this->assertSame('nonaktif', $geo->geocode($s2, $this->admin())->status);
            $this->assertNull($s2->fresh()->lat);
        }
    }

    // ------------------------------------------------------------------ UAT-06

    public function test_uat06_same_event_twice_and_late_offline_event_recorded_once_and_period_corrected(): void
    {
        $tel = app(Telemetry::class);
        $u = WorkshopParticipant::whereIn('status', Workshops::SEATED)->whereHas('workshop', fn ($q) => $q->where('status', 'dievaluasi'))->firstOrFail()->user;
        $late = now()->subDays(3)->setTime(10, 0);
        $lateDate = $late->copy()->timezone('Asia/Jakarta')->toDateString();
        UserDailyStatistic::where('user_id', $u->id)->where('local_date', $lateDate)->delete();
        $ev = ['event_id' => $this->uuid(), 'schema_version' => 1, 'event_type' => 'CLASS_CREATED', 'occurred_at' => $late->toIso8601String(), 'actor_uuid' => $u->uuid, 'metadata' => ['class_id' => 'k-1']];
        $ctx = ['kind' => 'service', 'source' => 'KELAS'];
        $r1 = $tel->ingest([$ev], $ctx);
        $r2 = $tel->ingest([$ev, $ev], $ctx);
        $this->assertSame('accepted', $r1[0]['status']);
        $this->assertSame(['duplicate', 'duplicate'], array_column($r2, 'status'));
        $this->assertSame(1, \App\Models\ActivityEvent::where('event_id', $ev['event_id'])->count());
        $row = \App\Models\ActivityEvent::where('event_id', $ev['event_id'])->first();
        $this->assertTrue((bool) $row->late, 'event offline terlambat ditandai');
        $this->assertSame($lateDate, $row->local_date instanceof \DateTimeInterface ? $row->local_date->format('Y-m-d') : substr((string) $row->local_date, 0, 10), 'event masuk ke hari terjadinya, bukan hari diterima');
        $stat = UserDailyStatistic::where('user_id', $u->id)->where('local_date', $lateDate)->first();
        $this->assertNotNull($stat, 'statistik hari terkait dihitung ulang');
        $this->assertGreaterThanOrEqual(1, $stat->meaningful_count);

        // Player offline: batch yang sama dikirim ulang → tidak menggandakan
        $device = PlayerDevice::where('verified_ifp', true)->firstOrFail();
        $raw = 'pmd_uji_'.Str::random(20);
        $device->forceFill(['credential_hash' => hash('sha256', $raw)])->save();
        $pev = ['event_id' => $this->uuid(), 'schema_version' => 1, 'event_type' => 'PLAYER_SESSION_COMPLETED', 'occurred_at' => now()->subDays(2)->toIso8601String(), 'metadata' => ['duration_sec' => 1200]];
        $h = ['Authorization' => 'Bearer '.$raw];
        $this->withHeaders($h)->postJson('/api/v1/player/sync', ['batch_id' => 'B-UJI-1', 'events' => [$pev]])->assertOk()->assertJsonPath('acks.0.status', 'accepted');
        $this->withHeaders($h)->postJson('/api/v1/player/sync', ['batch_id' => 'B-UJI-1', 'events' => [$pev]])->assertOk()->assertJsonPath('replayed', true)->assertJsonPath('acks.0.status', 'duplicate');
        $this->withHeaders($h)->postJson('/api/v1/player/sync', ['batch_id' => 'B-UJI-2', 'events' => [$pev]])->assertOk()->assertJsonPath('acks.0.status', 'duplicate');
        $this->assertSame(1, \App\Models\ActivityEvent::where('event_id', $pev['event_id'])->count());
        // Jam perangkat jauh di masa depan ditolak
        $fut = $pev + [];
        $fut['event_id'] = $this->uuid();
        $fut['occurred_at'] = now()->addDays(3)->toIso8601String();
        $this->withHeaders($h)->postJson('/api/v1/player/sync', ['batch_id' => 'B-UJI-3', 'events' => [$fut]])->assertOk()->assertJsonPath('acks.0.status', 'rejected');
    }

    // ------------------------------------------------------------------ UAT-07

    public function test_uat07_content_with_five_revisions_counts_once_and_non_ifp_player_not_in_ifp_kpi(): void
    {
        $tel = app(Telemetry::class);
        $u = WorkshopParticipant::whereIn('status', Workshops::SEATED)->whereHas('workshop', fn ($q) => $q->where('status', 'dievaluasi'))->firstOrFail()->user;
        $cid = $this->uuid();
        $before = LearningContent::where('creator_id', $u->id)->count();
        $mk = fn ($type, $meta, $ago) => ['event_id' => $this->uuid(), 'schema_version' => 1, 'event_type' => $type, 'occurred_at' => now()->subHours($ago)->toIso8601String(), 'actor_uuid' => $u->uuid, 'content_id' => $cid, 'metadata' => $meta];
        $events = [$mk('CONTENT_CREATED', ['title' => 'Pecahan senilai', 'subject' => 'Matematika'], 10)];
        for ($v = 2; $v <= 5; $v++) {
            $events[] = $mk('CONTENT_UPDATED', ['version' => $v, 'title' => 'Pecahan senilai v'.$v], 10 - $v);
        }
        $events[] = $mk('CONTENT_VALIDATED', ['validator_role' => 'guru', 'validator_name' => 'Kurator'], 1);
        $res = $tel->ingest($events, ['kind' => 'service', 'source' => 'STUDIO']);
        $this->assertSame(array_fill(0, 6, 'accepted'), array_column($res, 'status'));
        $this->assertSame($before + 1, LearningContent::where('creator_id', $u->id)->count(), 'satu materi meski lima revisi');
        $c = LearningContent::where('uuid', $cid)->firstOrFail();
        $this->assertSame(5, ContentVersion::where('content_id', $c->id)->count());
        $this->assertSame(5, (int) $c->version_count);
        $this->assertSame('validated', $c->status);
        // Validasi oleh AI ditolak
        $ai = $mk('CONTENT_VALIDATED', ['validator_role' => 'ai'], 0);
        $this->assertSame('rejected', $tel->ingest([$ai], ['kind' => 'service', 'source' => 'STUDIO'])[0]['status']);

        // IFP: sesi Player di perangkat non-IFP tidak menambah KPI pemanfaatan IFP
        $kpi = fn () => collect((new Analytics(Scope::for($this->admin()), Program::first()))->kpis(true))->firstWhere('code', 'pemanfaatan_ifp');
        $k0 = $kpi();
        $school = School::whereIn('id', \App\Models\SchoolDevice::where('is_ifp', true)->where('status', 'aktif')->pluck('school_id'))
            ->whereIn('id', WorkshopParticipant::whereIn('status', Workshops::SEATED)->pluck('school_id'))
            ->whereNotIn('id', \App\Models\ActivityEvent::where('type', 'PLAYER_SESSION_COMPLETED')->where('local_date', '>=', now()->subDays(29)->toDateString())->whereIn('device_id', PlayerDevice::where('verified_ifp', true)->select('id'))->select('school_id'))
            ->firstOrFail();
        $laptop = PlayerDevice::create(['device_code' => 'PLY-LPT-UJI', 'school_id' => $school->id, 'kind' => 'laptop', 'verified_ifp' => false, 'label' => 'Laptop guru', 'credential_hash' => hash('sha256', 'x'), 'status' => 'aktif']);
        $tel->ingest([['event_id' => $this->uuid(), 'schema_version' => 1, 'event_type' => 'PLAYER_SESSION_COMPLETED', 'occurred_at' => now()->subHour()->toIso8601String(), 'metadata' => ['duration_sec' => 900]]], ['kind' => 'device', 'source' => 'PLAYER', 'device' => $laptop]);
        $k1 = $kpi();
        $this->assertSame($k0['numerator'], $k1['numerator'], 'sesi laptop tidak dihitung sebagai pemanfaatan IFP');
        // Setelah perangkat diverifikasi sebagai IFP, sesi berikutnya dihitung
        $laptop->forceFill(['kind' => 'ifp', 'verified_ifp' => true])->save();
        $tel->ingest([['event_id' => $this->uuid(), 'schema_version' => 1, 'event_type' => 'PLAYER_SESSION_COMPLETED', 'occurred_at' => now()->subMinutes(30)->toIso8601String(), 'metadata' => ['duration_sec' => 900]]], ['kind' => 'device', 'source' => 'PLAYER', 'device' => $laptop]);
        $this->assertSame($k0['numerator'] + 1, $kpi()['numerator']);
    }

    // ------------------------------------------------------------------ UAT-08

    public function test_uat08_dinas_bandung_cannot_open_other_kabupaten_school_via_url_map_api_cache_or_export(): void
    {
        $other = $this->otherKabSchool();
        $own = $this->kabSchool();
        // Cache: gubernur (cakupan provinsi) memuat dashboard lebih dulu
        $gub = $this->as(self::GUBERNUR)->getJson('/api/gov/dashboard')->assertOk()->json();
        $this->app['auth']->forgetGuards();
        // URL langsung
        $this->as(self::DISDIK)->getJson('/api/gov/schools/'.$own->id)->assertOk();
        $this->as(self::DISDIK)->getJson('/api/gov/schools/'.$other->id)->assertNotFound();
        $this->assertTrue(AuditLog::where('action', 'akses_ditolak')->where('entity_id', (string) $other->id)->exists());
        // Daftar & peta
        $list = $this->as(self::DISDIK)->getJson('/api/gov/schools?per_page=200')->assertOk()->json('data');
        $this->assertNotContains($other->id, array_column($list, 'id'));
        $map = $this->as(self::DISDIK)->getJson('/api/gov/maps?zoom=16&bbox=90,-12,142,7')->assertOk()->json();
        $this->assertNotContains($other->id, array_column($map['points'], 'id'));
        $teachers = $this->as(self::DISDIK)->getJson('/api/gov/teachers?per_page=200')->assertOk()->json('data');
        $this->assertNotContains($other->npsn, array_column($teachers, 'npsn'));
        // Cache tidak bocor antar-scope
        $mine = $this->as(self::DISDIK)->getJson('/api/gov/dashboard')->assertOk()->json();
        $kabSchools = School::whereIn('region_id', Region::where('parent_id', Region::where('code', '32.04')->value('id'))->pluck('id'))->count();
        $this->assertLessThanOrEqual($kabSchools, $mine['counts']['schools']);
        $this->assertNotSame($gub['counts'], $mine['counts']);
        // API v1 dengan token pejabat
        $tok = $this->as(self::DISDIK)->postJson('/api/me/tokens', ['name' => 'Aplikasi dinas', 'days' => 30])->assertSuccessful()->json('token');
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => 'Bearer '.$tok])->getJson('/api/v1/government/schools/'.$other->id)->assertNotFound();
        $this->withHeaders(['Authorization' => 'Bearer '.$tok])->getJson('/api/v1/government/schools/'.$own->id)->assertOk();
        // Ekspor laporan
        $disdik = $this->user(self::DISDIK);
        Scope::forget();
        $rep = app(Reports::class)->build('sekolah', Scope::for($disdik), [], $disdik);
        $npsns = array_column(array_slice($rep['sheets'][array_key_first($rep['sheets'])], 1), 0);
        $this->assertContains($own->npsn, $npsns);
        $this->assertNotContains($other->npsn, $npsns);
        // Endpoint internal tertutup bagi pejabat
        $this->as(self::DISDIK)->getJson('/api/schools/'.$other->id)->assertForbidden();
    }

    // ------------------------------------------------------------------ UAT-09

    public function test_uat09_governor_aggregate_only_and_revoked_official_token_rejected(): void
    {
        $own = $this->kabSchool();
        $this->as(self::GUBERNUR)->getJson('/api/gov/dashboard')->assertOk()->assertJsonStructure(['kpis', 'counts', 'by_region']);
        $this->as(self::GUBERNUR)->getJson('/api/gov/teachers')->assertForbidden();
        $s = $this->as(self::GUBERNUR)->getJson('/api/gov/schools/'.$own->id)->assertOk()->json();
        $this->assertFalse($s['detail']);
        $this->assertArrayNotHasKey('teachers', $s, 'tidak ada nama guru untuk kepala daerah');
        $this->as(self::GUBERNUR)->postJson('/api/reports', ['type' => 'peserta', 'format' => 'xlsx'])->assertForbidden();
        $this->as(self::GUBERNUR)->postJson('/api/gov/follow-ups', ['school_id' => $own->id, 'title' => 'x', 'assigned_to' => 1, 'due_at' => now()->addDay()->toDateString()])->assertForbidden();
        // Admin tidak dapat memberi izin detail kepada gubernur
        $gub = $this->user(self::GUBERNUR);
        $this->as(self::ADMIN)->postJson("/api/admin/officials/{$gub->id}/assignments", ['organization_id' => $gub->organization_id, 'role_code' => 'gubernur', 'position_title' => 'Gubernur', 'valid_from' => now()->toDateString(),
            'approval_ref' => 'SK', 'scopes' => [['region_id' => Region::where('code', '32')->value('id'), 'permission' => 'detail']]])->assertStatus(422);

        // Pejabat dicabut: token lama dan sesi tidak lagi berlaku
        $this->app['auth']->forgetGuards();
        $tok = $this->as(self::DISDIK)->postJson('/api/me/tokens', ['name' => 'Ponsel', 'days' => 30])->assertSuccessful()->json('token');
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => 'Bearer '.$tok])->getJson('/api/v1/government/dashboard')->assertOk();
        $disdik = $this->user(self::DISDIK);
        $assign = \App\Models\GovernmentAssignment::where('user_id', $disdik->id)->where('status', 'aktif')->firstOrFail();
        $this->as(self::ADMIN)->postJson("/api/admin/assignments/{$assign->id}/revoke", ['reason' => 'Mutasi jabatan per SK uji'])->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => 'Bearer '.$tok])->getJson('/api/v1/government/dashboard')->assertUnauthorized();
        $this->as(self::DISDIK)->getJson('/api/gov/dashboard')->assertUnauthorized();
        // Mantan pejabat (penugasan sudah dicabut di data demo) tidak bisa masuk
        $this->app['auth']->forgetGuards();
        $this->post('/masuk', ['email' => 'mantan.kabid@bandungkab.pluto-demo.id', 'password' => config('hub.demo_password')])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    // ------------------------------------------------------------------ UAT-10

    public function test_uat10_zero_denominator_is_na_and_cross_workshop_teacher_counted_once(): void
    {
        $empty = Program::create(['organization_id' => Program::first()->organization_id, 'code' => 'PRG-KOSONG', 'name' => 'Program tanpa peserta', 'year' => 2027, 'region_id' => Region::where('code', '32.04')->value('id'), 'levels' => ['sd'], 'target_teachers' => 0, 'target_workshops' => 0, 'period_start' => '2027-01-01', 'period_end' => '2027-12-31', 'status' => 'aktif']);
        $k = collect((new Analytics(Scope::for($this->admin()), $empty))->kpis())->keyBy('code');
        foreach (['kelulusan', 'aktivasi_akun', 'mau', 'pemanfaatan_ifp', 'penyelesaian', 'peningkatan_nilai'] as $code) {
            $this->assertTrue($k[$code]['na'], "$code harus N/A saat penyebut 0");
            $this->assertNull($k[$code]['value']);
        }
        $this->as(self::DISDIK)->getJson('/api/gov/dashboard?program_id='.$empty->id)->assertOk();

        // Guru yang ikut dua angkatan dihitung satu kali
        $prog = Program::where('code', 'PGP-KBB-2026')->first();
        $an = new Analytics(Scope::for($this->admin()), $prog);
        $n0 = count($an->cohortUserIds());
        $p = WorkshopParticipant::where('status', 'completed')->firstOrFail();
        $w2 = Workshop::where('program_id', $prog->id)->where('id', '!=', $p->workshop_id)->where('status', 'selesai')->firstOrFail();
        WorkshopParticipant::create(['workshop_id' => $w2->id, 'user_id' => $p->user_id, 'school_id' => $p->school_id, 'status' => 'completed', 'source' => 'uji']);
        $an2 = new Analytics(Scope::for($this->admin()), $prog);
        $this->assertSame($n0, count($an2->cohortUserIds()));
        $cak = collect($an2->kpis())->firstWhere('code', 'cakupan_guru');
        $this->assertSame(WorkshopParticipant::whereIn('workshop_id', Workshop::where('program_id', $prog->id)->select('id'))->whereIn('status', ['attended', 'completed'])->distinct()->count('user_id'), $cak['numerator']);
        // Nilai KPI dapat direproduksi dari pembilang/penyebut
        foreach ($an2->kpis() as $kpi) {
            if (! $kpi['na'] && $kpi['unit'] === '%') {
                $this->assertEqualsWithDelta(round($kpi['numerator'] / $kpi['denominator'] * 100, 1), $kpi['value'], 0.11, $kpi['code']);
            }
        }
    }

    // ------------------------------------------------------------------ UAT-11

    public function test_uat11_alert_once_per_period_and_late_sync_triggers_reevaluation(): void
    {
        $crm = app(Crm::class);
        $first = $crm->evaluate();
        $count = Alert::count();
        $again = $crm->evaluate();
        $this->assertSame(0, $again['created'], 'alert tidak digandakan dalam periode yang sama');
        $this->assertSame($count, Alert::count());
        $this->assertSame(Alert::count(), Alert::distinct()->count('dedup_key'));

        // Guru dengan alert "belum login 7 hari" lalu data login offline terlambat masuk
        $a = Alert::where('rule', 'belum_login_7')->where('object_type', 'user')->whereIn('status', ['baru', 'divalidasi'])->firstOrFail();
        $u = User::findOrFail($a->object_id);
        $ev = ['event_id' => $this->uuid(), 'schema_version' => 1, 'event_type' => 'LOGIN_SUCCESS', 'occurred_at' => now()->subDays(2)->toIso8601String(), 'actor_uuid' => $u->uuid];
        $res = app(Telemetry::class)->ingest([$ev], ['kind' => 'service', 'source' => 'STUDIO']);
        $this->assertSame('accepted', $res[0]['status']);
        $this->assertSame('perlu_evaluasi', $a->fresh()->status, 'sinkron terlambat menandai alert untuk dievaluasi ulang');
        $r = $crm->evaluate();
        $this->assertGreaterThanOrEqual(1, $r['reevaluated_closed']);
        $this->assertSame('selesai', $a->fresh()->status);
        // Validasi & tugas dari alert
        $b = Alert::whereIn('status', ['baru'])->whereNotNull('school_id')->firstOrFail();
        $crm->validateAlert($b, true, 'Dikonfirmasi lewat telepon', $this->user('program@pluto-demo.id'));
        $t = $this->as('program@pluto-demo.id')->postJson('/api/tasks', ['alert_id' => $b->id, 'title' => 'Pendampingan', 'assigned_to' => $this->user('dukungan@pluto-demo.id')->id, 'due_at' => now()->addDays(5)->toDateString()])->assertSuccessful()->json();
        $this->assertSame('ditugaskan', $b->fresh()->status);
        $this->as('dukungan@pluto-demo.id')->postJson("/api/tasks/{$t['id']}/move", ['to' => 'in_progress'])->assertOk();
        $this->as('dukungan@pluto-demo.id')->postJson("/api/tasks/{$t['id']}/move", ['to' => 'resolved'])->assertStatus(422); // bukti & hasil wajib
        $this->as('dukungan@pluto-demo.id')->postJson("/api/tasks/{$t['id']}/move", ['to' => 'resolved', 'evidence' => 'Notulen kunjungan', 'result' => 'Guru sudah login'])->assertOk();
    }

    // ------------------------------------------------------------------ UAT-12

    public function test_uat12_access_control_mfa_backup_restore_load_log_redaction_and_export_audit(): void
    {
        // Akses
        $this->getJson('/api/me')->assertUnauthorized();
        $this->as('rina.kartika@sdnharapan.sch.id')->getJson('/api/admin/users')->assertForbidden();
        $this->as('rina.kartika@sdnharapan.sch.id')->getJson('/api/invoices')->assertForbidden();
        $this->as('operasional@eo.pluto-demo.id')->getJson('/api/schools')->assertForbidden();
        $this->as('operasional@eo.pluto-demo.id')->getJson('/api/gov/dashboard')->assertForbidden();
        $this->as('analis@pluto-demo.id')->postJson('/api/invoices', ['payer_name' => 'x', 'items' => [['description' => 'x', 'quantity' => 1, 'unit_price' => 1]]])->assertForbidden();
        $this->as('keuangan@pluto-demo.id')->getJson('/api/admin/audit')->assertForbidden();
        $eoW = Workshop::where('organizer_id', '!=', $this->user('operasional@eo.pluto-demo.id')->organization_id)->whereHas('rooms')->first();
        if ($eoW) {
            $this->as('operasional@eo.pluto-demo.id')->getJson("/api/workshops/{$eoW->id}/rooming")->assertForbidden();
        }

        // MFA: kata sandi benar saja tidak cukup
        $this->app['auth']->forgetGuards();
        $this->post('/masuk', ['email' => self::ADMIN, 'password' => config('hub.demo_password')])->assertRedirect('/mfa');
        $this->get('/app')->assertRedirect('/mfa');
        $this->getJson('/api/me')->assertUnauthorized();
        $this->post('/mfa', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->post('/mfa', ['code' => Totp::code($this->admin()->mfa_secret)])->assertRedirect();
        $this->getJson('/api/me')->assertOk()->assertJsonPath('user.email', self::ADMIN);

        // Redaksi log: kata sandi & token tidak pernah tersimpan di audit
        $this->as(self::ADMIN)->postJson('/api/admin/users', ['name' => 'Staf Baru', 'email' => 'staf.baru@pluto-demo.id', 'kind' => 'internal', 'role' => 'support', 'status' => 'aktif', 'password' => 'RahasiaSekali123'])->assertSuccessful();
        $this->post('/masuk', ['email' => 'tidakada@pluto-demo.id', 'password' => 'KataSandiRahasia!']);
        $tok = $this->as(self::ADMIN)->postJson('/api/admin/service-tokens', ['name' => 'Uji', 'source' => 'KELAS'])->assertSuccessful()->json('token');
        $dump = AuditLog::query()->get()->map(fn ($a) => json_encode([$a->before, $a->after]))->implode("\n");
        $this->assertStringNotContainsString('RahasiaSekali123', $dump);
        $this->assertStringNotContainsString('KataSandiRahasia!', $dump);
        $this->assertStringNotContainsString($tok, $dump);
        $this->assertSame(['password' => '[disensor]', 'nama' => 'x', 'nested' => ['token' => '[disensor]']], AuditLog::redact(['password' => 'p', 'nama' => 'x', 'nested' => ['token' => 't']]));
        $this->assertNull(ApiToken::where('token_hash', $tok)->first(), 'token disimpan sebagai hash');

        // Audit ekspor: laporan dibuat, diunduh lewat URL bertanda tangan, dan tercatat
        $this->app['auth']->forgetGuards();
        $id = $this->as(self::DISDIK)->postJson('/api/reports', ['type' => 'sekolah', 'format' => 'xlsx'])->assertStatus(202)->json('id');
        $rep = $this->as(self::DISDIK)->getJson('/api/reports/'.$id)->assertOk()->json();
        $this->assertSame('selesai', $rep['status']);
        $this->as(self::DISDIK)->get($rep['download_url'])->assertOk();
        $this->assertTrue(AuditLog::where('action', 'unduh_laporan')->where('actor_id', $this->user(self::DISDIK)->id)->exists());
        $this->as(self::DISDIK)->get(preg_replace('/signature=[^&]+/', 'signature=palsu', $rep['download_url']))->assertForbidden();
        $this->as('pengawas.soreang@bandungkab.pluto-demo.id')->get($rep['download_url'])->assertForbidden();

        // Uji beban ringan: 40 permintaan dashboard pejabat & 500 event per batch
        $t0 = microtime(true);
        for ($i = 0; $i < 40; $i++) {
            $this->as(self::GUBERNUR)->getJson('/api/gov/dashboard')->assertOk();
        }
        $dash = (microtime(true) - $t0) / 40;
        $this->assertLessThan(1.5, $dash, 'rata-rata respons dashboard pejabat < 1,5 detik');
        $teachers = User::where('kind', 'guru')->limit(50)->pluck('uuid');
        $batch = [];
        for ($i = 0; $i < 500; $i++) {
            $batch[] = ['event_id' => $this->uuid(), 'schema_version' => 1, 'event_type' => 'CLASS_CREATED', 'occurred_at' => now()->subMinutes($i)->toIso8601String(), 'actor_uuid' => $teachers[$i % $teachers->count()]];
        }
        $t1 = microtime(true);
        $resp = $this->withHeaders(['Authorization' => 'Bearer pms_demo_kelas_2026'])->postJson('/api/v1/events/batch', ['events' => $batch])->assertOk()->json();
        $ingest = microtime(true) - $t1;
        $this->assertSame(500, $resp['summary']['accepted'] ?? 0);
        $this->assertLessThan(30, $ingest, '500 event diproses < 30 detik');
        $this->withHeaders(['Authorization' => 'Bearer pms_demo_kelas_2026'])->postJson('/api/v1/events/batch', ['events' => array_fill(0, 501, $batch[0])])->assertStatus(422);
        fwrite(STDERR, sprintf("\n[UAT-12] dashboard pejabat rata-rata %.0f ms; 500 event %.2f s\n", $dash * 1000, $ingest));

        // Cadangan & pemulihan
        $s = School::orderBy('id')->first();
        $name = $s->name;
        $this->assertSame(0, Artisan::call('hub:backup'));
        $file = collect(glob(storage_path('app/backups/pluto-edukasi-*.jsonl.gz')))->sort()->last();
        $this->assertNotNull($file);
        $s->forceFill(['name' => 'RUSAK'])->save();
        $schools = School::count();
        School::where('npsn', '20990099')->delete();
        DB::table('regions')->insert(['code' => '99.99', 'type' => 'provinsi', 'name' => 'Sisipan setelah backup', 'source_version' => 'uji', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame(0, Artisan::call('hub:restore', ['file' => $file, '--force' => true]));
        $this->assertSame($name, School::find($s->id)->name);
        $this->assertSame($schools, School::count());
        $this->assertFalse(DB::table('regions')->where('code', '99.99')->exists());
        @unlink($file);
    }
}
