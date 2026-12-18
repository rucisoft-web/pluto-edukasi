<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Bab 2, 3, 15: identitas, wilayah, organisasi, sekolah, perangkat, audit. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('regions', function (Blueprint $t) {
            $t->id();
            $t->string('code', 20)->unique();
            $t->foreignId('parent_id')->nullable()->constrained('regions');
            $t->string('type', 20); // provinsi, kabupaten, kota, kecamatan, desa
            $t->string('name');
            $t->string('source_version', 60)->nullable();
            $t->decimal('center_lat', 10, 7)->nullable(); // hanya untuk tampilan peta wilayah, bukan lokasi sekolah
            $t->decimal('center_lng', 10, 7)->nullable();
            $t->timestamps();
            $t->index(['parent_id', 'type']);
        });

        Schema::create('organizations', function (Blueprint $t) {
            $t->id();
            $t->string('type', 30); // pt_sen, dinas_provinsi, cabang_dinas, dinas_kabkota, pemda, kkg, mgmp, event_organizer, sponsor, sekolah
            $t->string('name');
            $t->foreignId('region_id')->nullable()->constrained('regions');
            $t->string('address')->nullable();
            $t->string('contact_name')->nullable();
            $t->string('contact_email')->nullable();
            $t->string('contact_phone', 40)->nullable();
            $t->string('status', 20)->default('aktif');
            $t->timestamps();
            $t->index(['type', 'status']);
        });

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique(); // ARC-01: satu user UUID lintas modul
            $t->string('name');
            $t->string('email')->unique();
            $t->string('password')->nullable();
            $t->string('kind', 20); // internal, guru, pemerintah, eo
            $t->string('role', 30); // superadmin, program, finance, support, analyst, guru, pejabat, eo
            $t->string('status', 20)->default('aktif'); // pending, aktif, nonaktif
            $t->foreignId('organization_id')->nullable()->constrained('organizations');
            $t->string('phone', 40)->nullable();
            $t->text('mfa_secret')->nullable();
            $t->timestamp('mfa_enabled_at')->nullable();
            $t->timestamp('email_verified_at')->nullable();
            $t->timestamp('last_login_at')->nullable();
            $t->boolean('marketing_opt_out')->default(false);
            $t->string('timezone', 40)->nullable();
            $t->rememberToken();
            $t->timestamps();
            $t->index(['kind', 'status']);
        });

        Schema::create('sessions', function (Blueprint $t) {
            $t->string('id')->primary();
            $t->foreignId('user_id')->nullable()->index();
            $t->string('ip_address', 45)->nullable();
            $t->text('user_agent')->nullable();
            $t->longText('payload');
            $t->integer('last_activity')->index();
        });
        Schema::create('cache', function (Blueprint $t) {
            $t->string('key')->primary();
            $t->mediumText('value');
            $t->bigInteger('expiration')->index();
        });
        Schema::create('cache_locks', function (Blueprint $t) {
            $t->string('key')->primary();
            $t->string('owner');
            $t->bigInteger('expiration')->index();
        });
        Schema::create('jobs', function (Blueprint $t) {
            $t->id();
            $t->string('queue')->index();
            $t->longText('payload');
            $t->unsignedTinyInteger('attempts');
            $t->unsignedInteger('reserved_at')->nullable();
            $t->unsignedInteger('available_at');
            $t->unsignedInteger('created_at');
        });
        Schema::create('failed_jobs', function (Blueprint $t) {
            $t->id();
            $t->string('uuid')->unique();
            $t->text('connection');
            $t->text('queue');
            $t->longText('payload');
            $t->longText('exception');
            $t->timestamp('failed_at')->useCurrent();
        });

        Schema::create('schools', function (Blueprint $t) {
            $t->id();
            $t->string('npsn', 12)->unique(); // MD-02: string, unik
            $t->foreignId('region_id')->constrained('regions'); // kecamatan
            $t->string('name');
            $t->string('level', 20); // paud, sd, smp, sma, smk, slb, nonformal
            $t->string('ownership', 10); // negeri, swasta
            $t->string('address')->nullable();
            $t->string('village')->nullable();
            $t->string('phone', 40)->nullable();
            $t->string('email')->nullable();
            $t->string('principal_name')->nullable();
            $t->unsignedInteger('teacher_count')->nullable();
            $t->unsignedInteger('student_count')->nullable();
            $t->date('counts_as_of')->nullable();
            $t->decimal('lat', 10, 7)->nullable();
            $t->decimal('lng', 10, 7)->nullable();
            $t->string('location_status', 12)->default('none'); // none, pending, verified, rejected
            $t->string('location_source', 40)->nullable();
            $t->string('location_accuracy', 30)->nullable();
            $t->timestamp('location_verified_at')->nullable();
            $t->foreignId('location_verified_by')->nullable()->constrained('users');
            $t->string('source', 60)->nullable(); // Dapodik, impor, manual
            $t->string('status', 20)->default('terverifikasi'); // terverifikasi, menunggu
            $t->timestamp('verified_at')->nullable();
            $t->boolean('is_demo')->default(false);
            $t->timestamps();
            $t->index(['region_id', 'level']);
            $t->index('name');
        });

        Schema::create('school_requests', function (Blueprint $t) { // MD-03 antrean verifikasi
            $t->id();
            $t->string('npsn', 12)->nullable();
            $t->string('name');
            $t->string('level', 20)->nullable();
            $t->foreignId('region_id')->nullable()->constrained('regions');
            $t->string('address')->nullable();
            $t->foreignId('requested_by')->nullable()->constrained('users');
            $t->string('status', 20)->default('menunggu'); // menunggu, disetujui, ditolak
            $t->text('notes')->nullable();
            $t->foreignId('school_id')->nullable()->constrained('schools');
            $t->foreignId('handled_by')->nullable()->constrained('users');
            $t->timestamp('handled_at')->nullable();
            $t->timestamps();
        });

        Schema::create('school_location_changes', function (Blueprint $t) { // GIS-03
            $t->id();
            $t->foreignId('school_id')->constrained('schools');
            $t->decimal('old_lat', 10, 7)->nullable();
            $t->decimal('old_lng', 10, 7)->nullable();
            $t->decimal('new_lat', 10, 7)->nullable();
            $t->decimal('new_lng', 10, 7)->nullable();
            $t->string('old_status', 12)->nullable();
            $t->string('new_status', 12)->nullable();
            $t->string('source', 40)->nullable();
            $t->string('reason');
            $t->foreignId('actor_id')->nullable()->constrained('users');
            $t->timestamp('created_at')->nullable();
        });

        Schema::create('geocode_requests', function (Blueprint $t) { // GIS-01/02/07
            $t->id();
            $t->foreignId('school_id')->constrained('schools');
            $t->string('query');
            $t->string('provider', 30);
            $t->string('status', 20); // kandidat, tunggal, kosong, gagal, antre
            $t->json('candidates')->nullable();
            $t->unsignedTinyInteger('attempts')->default(1);
            $t->text('error')->nullable();
            $t->foreignId('requested_by')->nullable()->constrained('users');
            $t->timestamps();
        });

        Schema::create('player_devices', function (Blueprint $t) {
            $t->id();
            $t->string('device_code', 64)->unique(); // device ID Player
            $t->foreignId('school_id')->nullable()->constrained('schools');
            $t->string('kind', 20)->default('lainnya'); // ifp, laptop, lainnya
            $t->boolean('verified_ifp')->default(false);
            $t->string('label')->nullable();
            $t->string('credential_hash', 64)->nullable()->unique();
            $t->timestamp('last_sync_at')->nullable();
            $t->string('status', 20)->default('aktif');
            $t->timestamps();
        });

        Schema::create('school_devices', function (Blueprint $t) { // MD-05 inventaris IFP
            $t->id();
            $t->foreignId('school_id')->constrained('schools');
            $t->string('asset_no', 60);
            $t->string('brand', 60)->nullable();
            $t->string('os', 60)->nullable();
            $t->unsignedSmallInteger('year_received')->nullable();
            $t->string('source', 60)->nullable(); // DAK, APBD, CSR, mandiri
            $t->boolean('is_ifp')->default(true);
            $t->string('status', 20)->default('aktif'); // aktif, rusak, hilang, dihapus
            $t->string('connectivity', 20)->nullable(); // baik, terbatas, tidak_ada
            $t->foreignId('player_device_id')->nullable()->constrained('player_devices');
            $t->timestamps();
            $t->unique(['school_id', 'asset_no']);
        });

        Schema::create('teacher_profiles', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->unique()->constrained('users');
            $t->string('nip', 30)->nullable();
            $t->string('nuptk', 30)->nullable();
            $t->string('position', 60)->nullable(); // guru kelas, guru mapel, kepala sekolah
            $t->string('grade', 60)->nullable();
            $t->string('subject', 100)->nullable();
            $t->timestamp('privacy_accepted_at')->nullable();
            $t->timestamps();
        });

        Schema::create('teacher_school_histories', function (Blueprint $t) { // MD-04
            $t->id();
            $t->foreignId('user_id')->constrained('users');
            $t->foreignId('school_id')->constrained('schools');
            $t->date('valid_from');
            $t->date('valid_to')->nullable();
            $t->string('reason')->nullable();
            $t->foreignId('actor_id')->nullable()->constrained('users');
            $t->timestamps();
            $t->index(['user_id', 'valid_from']);
            $t->index(['school_id', 'valid_to']);
        });

        Schema::create('identity_conflicts', function (Blueprint $t) { // REG-02
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained('users');
            $t->foreignId('candidate_user_id')->nullable()->constrained('users');
            $t->string('reason');
            $t->json('payload')->nullable();
            $t->string('status', 20)->default('menunggu');
            $t->foreignId('handled_by')->nullable()->constrained('users');
            $t->text('resolution')->nullable();
            $t->timestamps();
        });

        Schema::create('api_tokens', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained('users');
            $t->string('name');
            $t->string('kind', 20); // user, service
            $t->string('source', 20)->nullable(); // STUDIO, PLAYER, KELAS, MARKETPLACE
            $t->string('token_hash', 64)->unique();
            $t->json('abilities')->nullable();
            $t->timestamp('last_used_at')->nullable();
            $t->timestamp('expires_at')->nullable();
            $t->timestamp('revoked_at')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users');
            $t->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $t) { // SEC-05 append-only
            $t->id();
            $t->foreignId('actor_id')->nullable()->constrained('users');
            $t->string('action', 60);
            $t->string('entity_type', 60)->nullable();
            $t->string('entity_id', 64)->nullable();
            $t->json('before')->nullable();
            $t->json('after')->nullable();
            $t->string('request_id', 64)->nullable();
            $t->string('ip', 45)->nullable();
            $t->timestamp('occurred_at')->useCurrent();
            $t->index(['entity_type', 'entity_id']);
            $t->index(['actor_id', 'occurred_at']);
            $t->index('action');
        });

        Schema::create('settings', function (Blueprint $t) {
            $t->string('key', 80)->primary();
            $t->json('value');
            $t->foreignId('updated_by')->nullable()->constrained('users');
            $t->timestamps();
        });

        Schema::create('notifications_inbox', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users');
            $t->string('title');
            $t->text('body')->nullable();
            $t->string('link')->nullable();
            $t->string('purpose', 20)->default('layanan');
            $t->timestamp('read_at')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'read_at']);
        });
    }

    public function down(): void
    {
        foreach (['notifications_inbox', 'settings', 'audit_logs', 'api_tokens', 'identity_conflicts', 'teacher_school_histories', 'teacher_profiles', 'school_devices', 'player_devices', 'geocode_requests', 'school_location_changes', 'school_requests', 'schools', 'failed_jobs', 'jobs', 'cache_locks', 'cache', 'sessions', 'users', 'organizations', 'regions'] as $tb) {
            Schema::dropIfExists($tb);
        }
    }
};
