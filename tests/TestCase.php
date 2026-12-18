<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * Basis uji Pluto Edukasi.
 * Data demo Kab. Bandung di-seed SEKALI ke berkas templat SQLite, lalu disalin untuk tiap uji.
 * TEST_MYSQL=1 → uji pada MySQL/MariaDB dari .env (di-seed sekali, tiap uji di-rollback).
 */
abstract class TestCase extends BaseTestCase
{
    private static ?string $template = null;
    private string $work = '';

    protected function setUp(): void
    {
        parent::setUp();
        config(['hub.demo_login' => true, 'hub.demo_mfa_hint' => true]);
        if (getenv('TEST_MYSQL')) {
            config(['database.default' => 'mysql']);
            if (! self::$template) {
                Artisan::call('migrate:fresh', ['--seed' => true, '--force' => true]);
                self::$template = 'mysql';
            }
            DB::beginTransaction();
            return;
        }
        $dir = sys_get_temp_dir();
        if (! self::$template) {
            self::$template = $dir.'/hub-template-'.getmypid().'.sqlite';
            touch(self::$template);
            $this->useDb(self::$template);
            Artisan::call('migrate:fresh', ['--seed' => true, '--force' => true]);
            DB::disconnect('sqlite');
        }
        $this->work = $dir.'/hub-work-'.getmypid().'.sqlite';
        copy(self::$template, $this->work);
        $this->useDb($this->work);
    }

    private function useDb(string $path): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => $path]);
        DB::purge('sqlite');
    }

    protected function user(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    /** Masuk sebagai pengguna (sesi web) dengan MFA terverifikasi. */
    protected function as(string $email): static
    {
        \App\Services\Scope::forget();
        return $this->actingAs($this->user($email))->withSession(['mfa_ok' => true]);
    }

    protected function tearDown(): void
    {
        if (getenv('TEST_MYSQL')) {
            DB::rollBack();
            parent::tearDown();
            return;
        }
        DB::disconnect('sqlite');
        parent::tearDown();
        @unlink($this->work);
    }
}
