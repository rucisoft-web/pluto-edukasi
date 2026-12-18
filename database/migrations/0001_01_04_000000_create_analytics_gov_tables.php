<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Bab 10, 11, 12, 13, 14, 16: telemetri, materi, pemerintah, KPI, laporan, pendampingan. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_events', function (Blueprint $t) { // ACT-03/04
            $t->id();
            $t->uuid('event_id')->unique();
            $t->foreignId('user_id')->nullable()->constrained('users');
            $t->foreignId('school_id')->nullable()->constrained('schools'); // snapshot sekolah saat kejadian
            $t->foreignId('device_id')->nullable()->constrained('player_devices');
            $t->string('content_uuid', 64)->nullable();
            $t->string('type', 40);
            $t->string('source', 20);
            $t->timestamp('occurred_at')->useCurrent();
            $t->timestamp('received_at')->useCurrent();
            $t->date('local_date');
            $t->unsignedSmallInteger('schema_version')->default(1);
            $t->boolean('meaningful')->default(false);
            $t->boolean('late')->default(false);
            $t->boolean('clock_skew')->default(false);
            $t->json('metadata')->nullable();
            $t->index(['user_id', 'occurred_at']);
            $t->index(['school_id', 'occurred_at']);
            $t->index(['local_date', 'type']);
            $t->index(['device_id', 'occurred_at']);
        });

        Schema::create('dead_letters', function (Blueprint $t) { // ARC-03
            $t->id();
            $t->string('source', 30);
            $t->string('reference', 100)->nullable();
            $t->json('payload');
            $t->text('error');
            $t->unsignedTinyInteger('attempts')->default(1);
            $t->string('status', 20)->default('gagal'); // gagal, diputar_ulang, diabaikan
            $t->timestamp('replayed_at')->nullable();
            $t->foreignId('replayed_by')->nullable()->constrained('users');
            $t->text('replay_result')->nullable();
            $t->timestamps();
        });

        Schema::create('user_sessions', function (Blueprint $t) { // ACT-01
            $t->id();
            $t->foreignId('user_id')->constrained('users');
            $t->string('session_ref', 100)->nullable();
            $t->string('source', 20);
            $t->timestamp('started_at')->useCurrent();
            $t->timestamp('ended_at')->nullable();
            $t->string('ip', 45)->nullable(); // keamanan, retensi terbatas
            $t->timestamps();
            $t->index(['user_id', 'started_at']);
        });

        Schema::create('learning_contents', function (Blueprint $t) { // CNT-01
            $t->id();
            $t->string('uuid', 64)->unique();
            $t->foreignId('creator_id')->nullable()->constrained('users');
            $t->foreignId('school_id')->nullable()->constrained('schools');
            $t->string('title');
            $t->string('level', 20)->nullable();
            $t->string('phase', 10)->nullable();
            $t->string('grade', 20)->nullable();
            $t->string('subject', 100)->nullable();
            $t->string('type', 40)->nullable();
            $t->text('objectives')->nullable();
            $t->string('status', 20)->default('draft'); // draft, validated, published, archived
            $t->timestamp('validated_at')->nullable();
            $t->string('validated_by_name')->nullable();
            $t->string('validator_role', 20)->nullable(); // guru, kurator
            $t->timestamp('published_at')->nullable();
            $t->string('marketplace_status', 30)->nullable();
            $t->boolean('excluded')->default(false); // CNT-02 duplikasi/template uji
            $t->string('excluded_reason')->nullable();
            $t->foreignId('workshop_id')->nullable()->constrained('workshops'); // atribusi
            $t->unsignedInteger('version_count')->default(1);
            $t->timestamp('source_created_at')->useCurrent();
            $t->timestamps();
            $t->index(['creator_id', 'source_created_at']);
            $t->index(['school_id', 'source_created_at']);
        });

        Schema::create('content_versions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('content_id')->constrained('learning_contents');
            $t->unsignedInteger('version');
            $t->timestamp('validated_at')->nullable();
            $t->timestamp('created_at')->nullable();
            $t->unique(['content_id', 'version']);
        });

        Schema::create('sync_logs', function (Blueprint $t) {
            $t->id();
            $t->string('batch_id', 64)->unique();
            $t->foreignId('device_id')->nullable()->constrained('player_devices');
            $t->string('source', 20);
            $t->unsignedInteger('count');
            $t->unsignedInteger('accepted')->default(0);
            $t->unsignedInteger('duplicate')->default(0);
            $t->unsignedInteger('rejected')->default(0);
            $t->json('result')->nullable();
            $t->timestamp('received_at')->useCurrent();
        });

        Schema::create('user_daily_statistics', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users');
            $t->foreignId('school_id')->nullable()->constrained('schools');
            $t->date('local_date');
            $t->unsignedInteger('login_count')->default(0);
            $t->unsignedInteger('meaningful_count')->default(0);
            $t->unsignedInteger('new_contents')->default(0);
            $t->unsignedInteger('playback_count')->default(0);
            $t->timestamps();
            $t->unique(['user_id', 'local_date']);
            $t->index(['school_id', 'local_date']);
        });

        Schema::create('school_daily_statistics', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained('schools');
            $t->date('local_date');
            $t->unsignedInteger('eligible_users')->default(0);
            $t->unsignedInteger('active_users')->default(0);
            $t->unsignedInteger('contents')->default(0);
            $t->unsignedInteger('ifp_sessions')->default(0);
            $t->unsignedInteger('device_sessions')->default(0);
            $t->timestamps();
            $t->unique(['school_id', 'local_date']);
        });

        Schema::create('government_assignments', function (Blueprint $t) { // GOV-01
            $t->id();
            $t->foreignId('user_id')->constrained('users');
            $t->foreignId('organization_id')->constrained('organizations');
            $t->string('role_code', 30); // gubernur, bupati, dinas_provinsi, dinas_kabkota, pengawas, kepala_sekolah
            $t->string('position_title');
            $t->date('valid_from');
            $t->date('valid_to')->nullable();
            $t->string('status', 20)->default('aktif'); // menunggu, aktif, dicabut
            $t->foreignId('approved_by')->nullable()->constrained('users');
            $t->timestamp('approved_at')->nullable();
            $t->string('approval_ref')->nullable();
            $t->timestamp('revoked_at')->nullable();
            $t->string('revoked_reason')->nullable();
            $t->timestamps();
        });

        Schema::create('government_access_scopes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('assignment_id')->constrained('government_assignments');
            $t->foreignId('region_id')->nullable()->constrained('regions');
            $t->foreignId('school_id')->nullable()->constrained('schools'); // pengawas/kepala sekolah
            $t->string('education_level', 20)->nullable(); // null = semua jenjang dalam wilayah
            $t->foreignId('program_id')->nullable()->constrained('programs');
            $t->string('permission', 20); // aggregate, detail, followup, export
            $t->timestamps();
        });

        Schema::create('data_sharing_agreements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->constrained('organizations');
            $t->string('number', 60)->nullable();
            $t->string('purpose');
            $t->json('allowed_fields');
            $t->unsignedSmallInteger('retention_months')->default(24);
            $t->date('effective_from');
            $t->date('effective_to')->nullable();
            $t->string('status', 20)->default('draft'); // draft, aktif, berakhir
            $t->timestamps();
        });

        Schema::create('kpi_definitions', function (Blueprint $t) {
            $t->id();
            $t->string('code', 40)->unique();
            $t->string('name');
            $t->string('formula_version', 20)->default('1');
            $t->string('unit', 10)->default('%');
            $t->text('numerator');
            $t->text('denominator')->nullable();
            $t->decimal('default_target', 10, 2)->nullable();
            $t->boolean('government_visible')->default(true);
            $t->unsignedSmallInteger('sort')->default(0);
            $t->timestamps();
        });

        Schema::create('kpi_targets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('kpi_id')->constrained('kpi_definitions');
            $t->foreignId('program_id')->constrained('programs');
            $t->foreignId('region_id')->nullable()->constrained('regions');
            $t->string('period', 20);
            $t->decimal('value', 10, 2);
            $t->unsignedSmallInteger('version')->default(1);
            $t->timestamps();
            $t->unique(['kpi_id', 'program_id', 'region_id', 'period', 'version'], 'kpi_targets_uq');
        });

        Schema::create('kpi_actuals', function (Blueprint $t) {
            $t->id();
            $t->foreignId('kpi_id')->constrained('kpi_definitions');
            $t->foreignId('program_id')->constrained('programs');
            $t->foreignId('target_id')->nullable()->constrained('kpi_targets');
            $t->string('period', 20);
            $t->decimal('numerator', 14, 2)->nullable();
            $t->decimal('denominator', 14, 2)->nullable();
            $t->decimal('value', 10, 2)->nullable(); // null = N/A
            $t->string('formula_version', 20);
            $t->timestamp('calculated_at')->useCurrent();
            $t->index(['program_id', 'kpi_id', 'calculated_at']);
        });

        Schema::create('report_snapshots', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('user_id')->constrained('users');
            $t->string('type', 40);
            $t->string('format', 10);
            $t->string('scope_hash', 64);
            $t->json('scope');
            $t->json('params');
            $t->date('period_from')->nullable();
            $t->date('period_to')->nullable();
            $t->string('status', 20)->default('antre'); // antre, proses, selesai, gagal
            $t->string('file_key')->nullable();
            $t->string('data_version', 40)->nullable();
            $t->text('error')->nullable();
            $t->unsignedInteger('downloads')->default(0);
            $t->timestamp('completed_at')->nullable();
            $t->timestamps();
        });

        Schema::create('alerts', function (Blueprint $t) { // CRM-01/04
            $t->id();
            $t->string('rule', 40);
            $t->string('object_type', 30);
            $t->unsignedBigInteger('object_id');
            $t->string('period', 20);
            $t->string('dedup_key', 150)->unique();
            $t->string('status', 20)->default('baru'); // baru, divalidasi, diabaikan, perlu_evaluasi, ditugaskan, selesai
            $t->unsignedTinyInteger('level')->default(1); // eskalasi
            $t->foreignId('school_id')->nullable()->constrained('schools');
            $t->foreignId('region_id')->nullable()->constrained('regions');
            $t->foreignId('program_id')->nullable()->constrained('programs');
            $t->json('details')->nullable();
            $t->foreignId('validated_by')->nullable()->constrained('users');
            $t->timestamp('validated_at')->nullable();
            $t->string('validation_note')->nullable();
            $t->timestamp('last_evaluated_at')->nullable();
            $t->timestamps();
            $t->index(['status', 'rule']);
        });

        Schema::create('follow_up_tasks', function (Blueprint $t) { // CRM-03
            $t->id();
            $t->foreignId('alert_id')->nullable()->constrained('alerts');
            $t->string('category', 40);
            $t->string('title');
            $t->string('object_type', 30)->nullable();
            $t->unsignedBigInteger('object_id')->nullable();
            $t->foreignId('school_id')->nullable()->constrained('schools');
            $t->foreignId('region_id')->nullable()->constrained('regions');
            $t->foreignId('program_id')->nullable()->constrained('programs');
            $t->foreignId('assigned_to')->nullable()->constrained('users');
            $t->foreignId('created_by')->nullable()->constrained('users');
            $t->date('due_at')->nullable();
            $t->string('priority', 10)->default('sedang');
            $t->string('status', 20)->default('open'); // open, assigned, in_progress, resolved, closed, reopened
            $t->text('evidence')->nullable();
            $t->text('result')->nullable();
            $t->timestamp('closed_at')->nullable();
            $t->timestamps();
            $t->index(['assigned_to', 'status']);
        });

        Schema::create('task_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('task_id')->constrained('follow_up_tasks');
            $t->foreignId('actor_id')->nullable()->constrained('users');
            $t->string('from', 20)->nullable();
            $t->string('to', 20)->nullable();
            $t->text('note')->nullable();
            $t->timestamp('created_at')->nullable();
        });

        Schema::create('support_tickets', function (Blueprint $t) { // CRM-06
            $t->id();
            $t->string('number', 30)->unique();
            $t->foreignId('user_id')->nullable()->constrained('users');
            $t->foreignId('organization_id')->nullable()->constrained('organizations');
            $t->foreignId('school_id')->nullable()->constrained('schools');
            $t->string('category', 30); // akses, materi, perangkat, billing, koreksi_data, lainnya
            $t->string('subject');
            $t->string('priority', 10)->default('sedang');
            $t->timestamp('sla_due_at')->useCurrent();
            $t->foreignId('assigned_to')->nullable()->constrained('users');
            $t->string('status', 20)->default('open'); // open, in_progress, waiting, resolved, closed
            $t->timestamp('resolved_at')->nullable();
            $t->timestamps();
        });

        Schema::create('ticket_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ticket_id')->constrained('support_tickets');
            $t->foreignId('author_id')->nullable()->constrained('users');
            $t->text('body');
            $t->string('attachment_path')->nullable();
            $t->string('attachment_name')->nullable();
            $t->boolean('internal')->default(false);
            $t->timestamps();
        });

        Schema::create('communications', function (Blueprint $t) { // CRM-05
            $t->id();
            $t->foreignId('user_id')->constrained('users');
            $t->string('channel', 20); // in_app, email, whatsapp
            $t->string('purpose', 20); // layanan, pemasaran
            $t->string('template', 60)->nullable();
            $t->string('subject')->nullable();
            $t->string('status', 20)->default('terkirim'); // terkirim, dilewati_optout, gagal
            $t->foreignId('task_id')->nullable()->constrained('follow_up_tasks');
            $t->timestamp('sent_at')->useCurrent();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['communications', 'ticket_messages', 'support_tickets', 'task_logs', 'follow_up_tasks', 'alerts', 'report_snapshots', 'kpi_actuals', 'kpi_targets', 'kpi_definitions', 'data_sharing_agreements', 'government_access_scopes', 'government_assignments', 'school_daily_statistics', 'user_daily_statistics', 'sync_logs', 'content_versions', 'learning_contents', 'user_sessions', 'dead_letters', 'activity_events'] as $tb) {
            Schema::dropIfExists($tb);
        }
    }
};
