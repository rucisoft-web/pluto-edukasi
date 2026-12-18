<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Bab 7, 8: membership, seat, invoice, pembayaran. Semua uang DECIMAL(18,2). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('memberships', function (Blueprint $t) { // MEM-02
            $t->id();
            $t->string('number', 40)->unique();
            $t->foreignId('plan_id')->constrained('membership_plans');
            $t->foreignId('payer_org_id')->nullable()->constrained('organizations');
            $t->foreignId('payer_user_id')->nullable()->constrained('users');
            $t->foreignId('school_id')->nullable()->constrained('schools'); // institusi
            $t->string('funding_source', 20); // mandiri, bos, apbd, apbn, sponsor, pt_sen
            $t->date('period_start');
            $t->date('period_end');
            $t->decimal('price', 18, 2); // tarif snapshot per seat per bulan
            $t->unsignedInteger('seat_limit');
            $t->foreignId('workshop_id')->nullable()->constrained('workshops');
            $t->string('status', 20)->default('pending'); // pending, trial, active, expired, suspended, cancelled
            $t->foreignId('approved_by')->nullable()->constrained('users');
            $t->timestamp('approved_at')->nullable();
            $t->string('approval_ref')->nullable(); // nomor SK/kontrak
            $t->foreignId('renewed_from_id')->nullable()->constrained('memberships');
            $t->boolean('auto_renew')->default(false);
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->index(['status', 'period_end']);
        });

        Schema::create('membership_seats', function (Blueprint $t) { // MEM-03
            $t->id();
            $t->foreignId('membership_id')->constrained('memberships');
            $t->foreignId('user_id')->constrained('users');
            $t->date('valid_from');
            $t->date('valid_to');
            $t->foreignId('transferred_from_id')->nullable()->constrained('membership_seats');
            $t->string('end_reason')->nullable();
            $t->foreignId('actor_id')->nullable()->constrained('users');
            $t->timestamps();
            $t->index(['user_id', 'valid_to']);
            $t->index(['membership_id', 'valid_to']);
        });

        Schema::create('invoices', function (Blueprint $t) { // BIL-01
            $t->id();
            $t->string('number', 40)->nullable()->unique(); // terisi saat terbit
            $t->foreignId('membership_id')->nullable()->constrained('memberships');
            $t->foreignId('payer_org_id')->nullable()->constrained('organizations');
            $t->foreignId('payer_user_id')->nullable()->constrained('users');
            $t->string('payer_name');
            $t->string('billing_address')->nullable();
            $t->date('period_start')->nullable();
            $t->date('period_end')->nullable();
            $t->string('status', 20)->default('draft'); // draft, issued, partially_paid, paid, overdue, void
            $t->timestamp('issued_at')->nullable();
            $t->date('due_at')->nullable();
            $t->decimal('subtotal', 18, 2)->default(0);
            $t->decimal('discount', 18, 2)->default(0);
            $t->decimal('tax', 18, 2)->default(0);
            $t->decimal('total', 18, 2)->default(0);
            $t->decimal('paid_amount', 18, 2)->default(0);
            $t->decimal('credit_amount', 18, 2)->default(0);
            $t->string('void_reason')->nullable();
            $t->string('funding_source', 20)->nullable();
            $t->text('notes')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users');
            $t->timestamps();
            $t->index(['status', 'due_at']);
        });

        Schema::create('invoice_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('invoice_id')->constrained('invoices');
            $t->foreignId('membership_id')->nullable()->constrained('memberships');
            $t->string('description');
            $t->decimal('quantity', 12, 2);
            $t->unsignedSmallInteger('months')->default(1);
            $t->decimal('unit_price', 18, 2);
            $t->decimal('discount', 18, 2)->default(0);
            $t->decimal('tax_rate', 5, 2)->default(0);
            $t->decimal('tax', 18, 2)->default(0);
            $t->decimal('line_total', 18, 2);
            $t->timestamps();
        });

        Schema::create('credit_notes', function (Blueprint $t) {
            $t->id();
            $t->string('number', 40)->unique();
            $t->foreignId('invoice_id')->constrained('invoices');
            $t->decimal('amount', 18, 2);
            $t->string('reason');
            $t->foreignId('issued_by')->nullable()->constrained('users');
            $t->timestamps();
        });

        Schema::create('payments', function (Blueprint $t) { // BIL-03
            $t->id();
            $t->string('external_ref', 80)->unique();
            $t->string('method', 20); // transfer, manual, gateway
            $t->decimal('amount', 18, 2);
            $t->timestamp('paid_at')->useCurrent();
            $t->string('payer_name')->nullable();
            $t->string('proof_path')->nullable();
            $t->string('proof_name')->nullable();
            $t->string('status', 20)->default('pending'); // pending, verified, rejected
            $t->foreignId('verified_by')->nullable()->constrained('users');
            $t->timestamp('verified_at')->nullable();
            $t->string('reject_reason')->nullable();
            $t->foreignId('recorded_by')->nullable()->constrained('users');
            $t->timestamps();
        });

        Schema::create('payment_allocations', function (Blueprint $t) { // BIL-04
            $t->id();
            $t->foreignId('payment_id')->constrained('payments');
            $t->foreignId('invoice_id')->constrained('invoices');
            $t->decimal('amount', 18, 2);
            $t->foreignId('actor_id')->nullable()->constrained('users');
            $t->timestamps();
            $t->index('invoice_id');
        });

        Schema::create('webhook_receipts', function (Blueprint $t) { // BIL-05
            $t->id();
            $t->string('provider', 30);
            $t->string('event_id', 100);
            $t->boolean('signature_ok');
            $t->json('payload');
            $t->string('result', 40)->nullable();
            $t->timestamp('processed_at')->nullable();
            $t->timestamps();
            $t->unique(['provider', 'event_id']);
        });
    }

    public function down(): void
    {
        foreach (['webhook_receipts', 'payment_allocations', 'payments', 'credit_notes', 'invoice_items', 'invoices', 'membership_seats', 'memberships'] as $tb) {
            Schema::dropIfExists($tb);
        }
    }
};
