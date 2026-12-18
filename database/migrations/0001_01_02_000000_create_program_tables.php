<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Bab 4, 5, 6: program, workshop, akomodasi, registrasi, kehadiran, asesmen, sertifikat. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('membership_plans', function (Blueprint $t) { // MEM-01
            $t->id();
            $t->string('code', 30);
            $t->unsignedInteger('version')->default(1);
            $t->string('name');
            $t->string('type', 20); // free, trial, workshop, individual, school, government, sponsored
            $t->decimal('price', 18, 2)->default(0); // per seat per bulan
            $t->unsignedSmallInteger('duration_months')->default(12);
            $t->unsignedInteger('ai_quota')->nullable(); // per bulan
            $t->json('features')->nullable();
            $t->unsignedInteger('default_seats')->default(1);
            $t->date('effective_from');
            $t->date('effective_to')->nullable();
            $t->boolean('active')->default(true);
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->unique(['code', 'version']);
        });

        Schema::create('programs', function (Blueprint $t) { // WS-01
            $t->id();
            $t->foreignId('organization_id')->constrained('organizations'); // pemilik
            $t->foreignId('sponsor_id')->nullable()->constrained('organizations');
            $t->string('code', 40)->unique();
            $t->string('name');
            $t->unsignedSmallInteger('year');
            $t->foreignId('region_id')->constrained('regions');
            $t->json('levels'); // jenjang sasaran
            $t->unsignedInteger('target_teachers')->default(0);
            $t->unsignedInteger('target_workshops')->default(0);
            $t->decimal('budget', 18, 2)->default(0);
            $t->date('period_start');
            $t->date('period_end');
            $t->string('timezone', 40)->default('Asia/Jakarta');
            $t->string('status', 20)->default('aktif'); // draft, aktif, selesai, batal
            $t->json('pass_policy')->nullable();
            $t->text('description')->nullable();
            $t->timestamps();
        });

        Schema::create('workshops', function (Blueprint $t) { // WS-02
            $t->id();
            $t->foreignId('program_id')->constrained('programs');
            $t->string('code', 40)->unique();
            $t->unsignedInteger('batch_no')->nullable();
            $t->string('name');
            $t->foreignId('organizer_id')->nullable()->constrained('organizations'); // Event Organizer pelaksana
            $t->string('venue_name')->nullable(); // lokasi/tempat (teks)
            $t->foreignId('region_id')->nullable()->constrained('regions'); // kecamatan sasaran
            $t->dateTime('start_at');
            $t->dateTime('end_at');
            $t->string('timezone', 40)->default('Asia/Jakarta');
            $t->unsignedInteger('capacity');
            $t->unsignedSmallInteger('jp');
            $t->string('method', 20)->default('luring');
            $t->decimal('fee', 18, 2)->default(0);
            $t->foreignId('plan_id')->nullable()->constrained('membership_plans'); // paket layanan
            $t->unsignedSmallInteger('mentoring_months')->default(3);
            $t->string('status', 20)->default('draft');
            $t->string('cancel_reason')->nullable();
            $t->string('registration_token', 40)->unique();
            $t->dateTime('registration_closes_at')->nullable();
            $t->json('pass_policy')->nullable();
            $t->timestamp('policy_locked_at')->nullable();
            $t->timestamp('reconciled_at')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->index(['program_id', 'status']);
        });

        Schema::create('workshop_status_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('workshops');
            $t->string('from', 20)->nullable();
            $t->string('to', 20);
            $t->string('reason')->nullable();
            $t->foreignId('actor_id')->nullable()->constrained('users');
            $t->timestamp('created_at')->nullable();
        });

        Schema::create('instructors', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('expertise')->nullable();
            $t->foreignId('user_id')->nullable()->constrained('users');
            $t->string('phone', 40)->nullable();
            $t->string('status', 20)->default('aktif');
            $t->timestamps();
        });

        Schema::create('workshop_sessions', function (Blueprint $t) { // WS-04
            $t->id();
            $t->foreignId('workshop_id')->constrained('workshops');
            $t->string('title');
            $t->dateTime('starts_at');
            $t->dateTime('ends_at');
            $t->unsignedSmallInteger('jp');
            $t->foreignId('instructor_id')->nullable()->constrained('instructors');
            $t->string('room', 60)->nullable();
            $t->string('material')->nullable();
            $t->unsignedInteger('capacity')->nullable();
            $t->timestamps();
            $t->index(['workshop_id', 'starts_at']);
        });

        Schema::create('workshop_participants', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('workshops');
            $t->foreignId('user_id')->constrained('users');
            $t->foreignId('school_id')->nullable()->constrained('schools'); // snapshot sekolah saat registrasi
            $t->string('status', 20)->default('pending'); // pending, verified, confirmed, waitlisted, attended, completed, rejected, cancelled
            $t->string('status_reason')->nullable();
            $t->unsignedInteger('waitlist_no')->nullable();
            $t->string('source', 20)->default('registrasi');
            $t->string('position', 60)->nullable();
            $t->string('grade_subject', 120)->nullable();
            $t->timestamp('verified_at')->nullable();
            $t->timestamp('confirmed_at')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->timestamps();
            $t->unique(['workshop_id', 'user_id']); // REG-04
            $t->index(['workshop_id', 'status']);
            $t->index('user_id');
        });

        Schema::create('registration_otps', function (Blueprint $t) { // REG-02
            $t->id();
            $t->foreignId('workshop_id')->constrained('workshops');
            $t->string('email');
            $t->string('code_hash', 64);
            $t->json('payload');
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->timestamp('expires_at')->useCurrent();
            $t->timestamp('used_at')->nullable();
            $t->timestamps();
            $t->index(['email', 'workshop_id']);
        });

        Schema::create('workshop_attendances', function (Blueprint $t) { // ATT-01/02
            $t->id();
            $t->foreignId('participant_id')->constrained('workshop_participants');
            $t->foreignId('session_id')->constrained('workshop_sessions');
            $t->timestamp('checked_at')->useCurrent();
            $t->string('status', 20)->default('hadir'); // hadir, izin, sakit, tidak_hadir
            $t->string('method', 20)->default('qr'); // qr, manual
            $t->foreignId('corrected_by')->nullable()->constrained('users');
            $t->string('reason')->nullable();
            $t->timestamps();
            $t->unique(['participant_id', 'session_id']);
        });

        Schema::create('assessments', function (Blueprint $t) { // ATT-03
            $t->id();
            $t->foreignId('participant_id')->constrained('workshop_participants');
            $t->string('type', 20); // pre, post, microteaching
            $t->string('form_version', 20)->default('v1');
            $t->unsignedTinyInteger('attempt')->default(1);
            $t->decimal('score', 5, 2);
            $t->decimal('max_score', 5, 2)->default(100);
            $t->boolean('passed')->nullable();
            $t->timestamp('taken_at')->useCurrent();
            $t->foreignId('recorded_by')->nullable()->constrained('users');
            $t->timestamps();
            $t->unique(['participant_id', 'type', 'attempt']);
        });

        Schema::create('practice_tasks', function (Blueprint $t) { // ATT-04
            $t->id();
            $t->foreignId('participant_id')->constrained('workshop_participants');
            $t->string('content_uuid', 64)->nullable();
            $t->string('title');
            $t->string('rubric_version', 20)->default('R1');
            $t->decimal('score', 5, 2)->nullable();
            $t->string('status', 20)->default('dikumpulkan'); // dikumpulkan, revisi, lulus, tidak_lulus
            $t->text('notes')->nullable();
            $t->json('rubric_scores')->nullable();
            $t->foreignId('reviewer_id')->nullable()->constrained('users');
            $t->timestamp('reviewed_at')->nullable();
            $t->unsignedSmallInteger('revision')->default(0);
            $t->timestamps();
        });

        Schema::create('practice_task_reviews', function (Blueprint $t) {
            $t->id();
            $t->foreignId('task_id')->constrained('practice_tasks');
            $t->unsignedSmallInteger('revision');
            $t->decimal('score', 5, 2)->nullable();
            $t->string('status', 20);
            $t->text('notes')->nullable();
            $t->json('rubric_scores')->nullable();
            $t->foreignId('reviewer_id')->nullable()->constrained('users');
            $t->timestamp('created_at')->nullable();
        });

        Schema::create('workshop_surveys', function (Blueprint $t) { // ATT-05
            $t->id();
            $t->foreignId('participant_id')->unique()->constrained('workshop_participants');
            $t->unsignedTinyInteger('overall');
            $t->unsignedTinyInteger('material')->nullable();
            $t->unsignedTinyInteger('instructor')->nullable();
            $t->unsignedTinyInteger('venue')->nullable();
            $t->text('obstacles')->nullable();
            $t->text('suggestion')->nullable();
            $t->timestamps();
        });

        Schema::create('certificates', function (Blueprint $t) { // ATT-06
            $t->id();
            $t->foreignId('participant_id')->unique()->constrained('workshop_participants');
            $t->string('serial', 40)->unique();
            $t->string('verify_code', 40)->unique();
            $t->timestamp('issued_at')->useCurrent();
            $t->foreignId('issued_by')->nullable()->constrained('users');
            $t->timestamp('revoked_at')->nullable();
            $t->string('revoked_reason')->nullable();
            $t->json('snapshot');
            $t->timestamps();
        });

        Schema::create('rooms', function (Blueprint $t) { // WS-06
            $t->id();
            $t->foreignId('workshop_id')->constrained('workshops');
            $t->string('number', 20);
            $t->string('type', 20)->default('twin');
            $t->unsignedTinyInteger('capacity');
            $t->string('gender', 10)->nullable();
            $t->timestamps();
            $t->unique(['workshop_id', 'number']);
        });

        Schema::create('room_allocations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('room_id')->constrained('rooms');
            $t->foreignId('participant_id')->constrained('workshop_participants');
            $t->date('stay_from');
            $t->date('stay_to'); // tanggal check-out
            $t->string('special_needs', 120)->nullable(); // dibatasi: kebutuhan layanan yang relevan
            $t->string('diet', 60)->nullable();
            $t->timestamps();
            $t->index(['participant_id']);
        });

        Schema::create('workshop_costs', function (Blueprint $t) { // WS-08
            $t->id();
            $t->foreignId('workshop_id')->constrained('workshops');
            $t->string('component', 60);
            $t->string('funding', 20); // program, internal
            $t->decimal('planned_amount', 18, 2)->default(0);
            $t->decimal('actual_amount', 18, 2)->nullable();
            $t->string('document_path')->nullable();
            $t->string('document_name')->nullable();
            $t->string('status', 20)->default('draft'); // draft, diajukan, disetujui, ditolak
            $t->foreignId('approved_by')->nullable()->constrained('users');
            $t->timestamp('approved_at')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['workshop_costs', 'room_allocations', 'rooms', 'certificates', 'workshop_surveys', 'practice_task_reviews', 'practice_tasks', 'assessments', 'workshop_attendances', 'registration_otps', 'workshop_participants', 'workshop_sessions', 'instructors', 'workshop_status_logs', 'workshops', 'programs', 'membership_plans'] as $tb) {
            Schema::dropIfExists($tb);
        }
    }
};
