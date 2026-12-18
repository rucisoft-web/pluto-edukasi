<?php

use App\Models\User;
use App\Services\Billing;
use App\Services\Crm;
use App\Services\Memberships;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// cPanel: cron menjalankan "php artisan schedule:run" tiap menit.
Schedule::command('queue:work --stop-when-empty --max-time=55 --tries=2')->everyMinute()->withoutOverlapping();
Schedule::call(fn () => app(Crm::class)->evaluate())->name('hub-alerts')->everyFifteenMinutes()->withoutOverlapping();
Schedule::call(function () {
    app(Memberships::class)->expireDue();
    app(Billing::class)->markOverdue();
})->name('hub-daily')->dailyAt('00:15');
Schedule::command('hub:backup')->dailyAt('01:30')->withoutOverlapping();
// Retensi teknis (ditinjau): log IP sesi > 90 hari dikosongkan. Penghapusan data lain tidak otomatis sebelum jadwal retensi disahkan.
Schedule::call(fn () => \App\Models\UserSession::where('started_at', '<', now()->subDays(90))->whereNotNull('ip')->update(['ip' => null]))->name('hub-retensi-ip')->daily();

Artisan::command('hub:alerts', fn () => $this->info(json_encode(app(Crm::class)->evaluate())))->purpose('Evaluasi aturan alert pendampingan sekarang');
Artisan::command('hub:recompute {--days=30}', function () {
    $from = now()->subDays((int) $this->option('days'))->toDateString();
    $pairs = \App\Models\ActivityEvent::where('local_date', '>=', $from)->whereNotNull('user_id')->select('user_id', 'local_date')->distinct()->get();
    foreach ($pairs as $p) {
        \App\Services\Telemetry::recomputeUserDay($p->user_id, $p->local_date->toDateString());
    }
    $sp = \App\Models\ActivityEvent::where('local_date', '>=', $from)->whereNotNull('school_id')->select('school_id', 'local_date')->distinct()->get();
    foreach ($sp as $p) {
        \App\Services\Telemetry::recomputeSchoolDay($p->school_id, $p->local_date->toDateString());
    }
    $this->info('Dihitung ulang: '.$pairs->count().' hari-guru, '.$sp->count().' hari-sekolah.');
})->purpose('Hitung ulang agregasi harian');

// php artisan hub:admin admin@rucisoft.id "Nama Admin"
Artisan::command('hub:admin {email} {name?}', function (string $email, ?string $name = null) {
    $password = $this->secret('Kata sandi baru (min. 10 karakter)');
    if (! $password || strlen($password) < 10) {
        $this->error('Kata sandi minimal 10 karakter.');
        return 1;
    }
    if ($password !== $this->secret('Ulangi kata sandi')) {
        $this->error('Kata sandi tidak sama.');
        return 1;
    }
    if (! \App\Models\KpiDefinition::exists()) {
        $this->call('db:seed', ['--class' => 'BaseSeeder', '--force' => true]);
        $this->info('Definisi KPI, paket layanan awal, dan organisasi PT SEN sudah diisi.');
    }
    if (! \App\Models\CmsProduct::exists()) {
        $this->call('db:seed', ['--class' => 'CmsSeeder', '--force' => true]);
        $this->info('Isi awal situs (halaman lima produk) sudah diisi.');
    }
    $user = User::firstOrNew(['email' => strtolower($email)]);
    $user->fill(['name' => $name ?: ($user->name ?: 'Admin Pluto Edukasi'), 'kind' => 'internal', 'role' => 'superadmin', 'status' => 'aktif', 'email_verified_at' => now()]);
    $user->password = $password;
    $user->organization_id = \App\Models\Organization::where('type', 'pt_sen')->value('id');
    $user->save();
    $this->info(($user->wasRecentlyCreated ? 'Admin dibuat: ' : 'Admin diperbarui: ').$user->email.' (MFA diatur saat masuk pertama).');
    return 0;
})->purpose('Buat atau perbarui akun admin PT SEN');

/*
 * Cadangan logis basis data (portabel MySQL/MariaDB ↔ SQLite): seluruh tabel aplikasi → JSON Lines terkompresi gzip.
 * Pelengkap cadangan cPanel. Berkas disimpan di storage/app/backups (di luar public_html).
 */

Artisan::command('hub:backup {--keep=14}', function () {
    $tables = array_values(array_diff(array_map(fn ($t) => $t['name'], \Illuminate\Support\Facades\Schema::getTables()), ['sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'migrations']));
    $dir = storage_path('app/backups');
    @mkdir($dir, 0750, true);
    $file = $dir.'/pluto-edukasi-'.now()->format('Ymd-His').'.jsonl.gz';
    $gz = gzopen($file, 'wb6');
    $rows = 0;
    gzwrite($gz, json_encode(['_meta' => ['app' => 'pluto-edukasi', 'created_at' => now()->toIso8601String(), 'driver' => \Illuminate\Support\Facades\DB::getDriverName(), 'tables' => $tables]])."\n");
    foreach ($tables as $t) {
        $q = \Illuminate\Support\Facades\DB::table($t);
        $cols = \Illuminate\Support\Facades\Schema::getColumnListing($t);
        in_array('id', $cols, true) ? $q->orderBy('id') : $q->orderBy($cols[0]);
        foreach ($q->cursor() as $r) {
            gzwrite($gz, json_encode(['t' => $t, 'r' => (array) $r], JSON_UNESCAPED_UNICODE)."\n");
            $rows++;
        }
    }
    gzclose($gz);
    $all = glob($dir.'/pluto-edukasi-*.jsonl.gz');
    rsort($all);
    foreach (array_slice($all, (int) $this->option('keep')) as $old) {
        @unlink($old);
    }
    \App\Models\AuditLog::record('backup_dibuat', ['Backup', basename($file)], null, ['tabel' => count($tables), 'baris' => $rows], null);
    $this->info("Cadangan: $file (".count($tables)." tabel, $rows baris)");
    return 0;
})->purpose('Buat cadangan logis basis data ke storage/app/backups');

Artisan::command('hub:restore {file} {--force}', function (string $file) {
    $path = is_file($file) ? $file : storage_path('app/backups/'.basename($file));
    if (! is_file($path)) {
        $this->error('Berkas cadangan tidak ditemukan.');
        return 1;
    }
    if (! $this->option('force') && ! $this->confirm('Semua data saat ini akan DIGANTI isi cadangan. Lanjutkan?')) {
        return 1;
    }
    $gz = gzopen($path, 'rb');
    $meta = json_decode(gzgets($gz, 10_000_000), true)['_meta'] ?? null;
    if (! in_array($meta['app'] ?? '', ['pluto-edukasi', 'pluto-hub'], true)) {
        $this->error('Bukan berkas cadangan Pluto Edukasi.');
        return 1;
    }
    $db = \Illuminate\Support\Facades\DB::connection();
    \Illuminate\Support\Facades\Schema::disableForeignKeyConstraints();
    foreach (array_reverse($meta['tables']) as $t) {
        $db->table($t)->delete();
    }
    $buf = [];
    $n = 0;
    $flush = function () use (&$buf, $db) {
        foreach ($buf as $t => $rows) {
            foreach (array_chunk($rows, 200) as $c) {
                $db->table($t)->insert($c);
            }
        }
        $buf = [];
    };
    while (($line = gzgets($gz, 50_000_000)) !== false) {
        $d = json_decode($line, true);
        if (! isset($d['t'])) {
            continue;
        }
        $buf[$d['t']][] = $d['r'];
        if (++$n % 1000 === 0) {
            $flush();
        }
    }
    $flush();
    gzclose($gz);
    \Illuminate\Support\Facades\Schema::enableForeignKeyConstraints();
    \Illuminate\Support\Facades\Cache::flush();
    \App\Models\AuditLog::record('backup_dipulihkan', ['Backup', basename($path)], null, ['baris' => $n], null);
    $this->info("Dipulihkan $n baris dari ".basename($path));
    return 0;
})->purpose('Pulihkan basis data dari cadangan hub:backup');
