<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Clinic v0 schema.
 *
 * - Money columns are integer piasters (قرش): 15000 = 150.00 EGP.
 * - Timestamps are stored in UTC and shown in Africa/Cairo.
 * - On purpose (later episodes fix them on camera):
 *     * NO database constraint against two bookings for the same doctor at the same time.
 *     * patients.phone is NOT unique and is written in several formats.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('area');
            $table->string('phone', 32);
            $table->time('opens_at');
            $table->time('closes_at');
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreign('branch_id')->references('id')->on('branches')->nullOnDelete();
        });

        Schema::create('doctors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained();
            $table->string('specialty', 32); // internal, pediatrics, dental, dermatology, gynecology
            $table->string('title');
            $table->unsignedInteger('consultation_fee'); // piasters
            $table->timestamps();
        });

        Schema::create('doctor_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('doctor_id')->constrained();
            $table->foreignId('branch_id')->constrained();
            $table->unsignedTinyInteger('weekday'); // 0 = Sunday ... 6 = Saturday (Carbon dayOfWeek)
            $table->time('starts_at'); // Cairo local time
            $table->time('ends_at');
            $table->unsignedSmallInteger('slot_minutes');
            $table->timestamps();
        });

        Schema::create('doctor_leaves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('doctor_id')->constrained();
            $table->date('from_date');
            $table->date('to_date');
            $table->string('reason');
            $table->timestamps();
        });

        Schema::create('clinic_holidays', function (Blueprint $table) {
            $table->id();
            $table->date('date')->unique();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('insurance_companies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedTinyInteger('coverage_percent');
            $table->unsignedSmallInteger('payment_terms_days');
            $table->timestamps();
        });

        Schema::create('patients', function (Blueprint $table) {
            $table->id();
            $table->string('file_no', 16)->unique(); // P-000123
            $table->string('name');
            $table->string('gender', 1); // m / f
            $table->date('birth_date');
            $table->string('phone', 32)->nullable(); // NOT unique, any format (trap)
            $table->string('phone_normalized', 16)->nullable()->index(); // 01xxxxxxxxx
            $table->string('national_id', 14)->nullable();
            $table->foreignId('guardian_id')->nullable()->constrained('patients');
            $table->foreignId('home_branch_id')->constrained('branches');
            $table->foreignId('insurance_company_id')->nullable()->constrained();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index('name');
        });

        Schema::create('appointments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained();
            $table->foreignId('doctor_id')->constrained();
            $table->foreignId('branch_id')->constrained();
            $table->timestamp('starts_at'); // UTC
            $table->timestamp('ends_at');
            // pending_approval, booked, confirmed, arrived, done, no_show, cancelled_by_patient, cancelled_by_clinic
            $table->string('status', 32)->index();
            // reception, phone, whatsapp, ai_agent
            $table->string('source', 16);
            $table->text('patient_note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->string('cancelled_reason')->nullable();
            $table->timestamps();
            // Plain index only. No unique / EXCLUDE constraint on purpose (week 4 adds it).
            $table->index(['doctor_id', 'starts_at']);
            $table->index(['branch_id', 'starts_at']);
        });

        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('specialty', 32)->nullable();
            $table->unsignedInteger('price'); // piasters
            $table->unsignedSmallInteger('duration_minutes');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('appointment_id')->nullable()->constrained(); // null = walk-in
            $table->foreignId('patient_id')->constrained();
            $table->foreignId('doctor_id')->constrained();
            $table->foreignId('branch_id')->constrained();
            $table->timestamp('visit_at');
            $table->string('reason')->nullable();
            $table->text('doctor_notes')->nullable(); // administrative placeholder text only
            $table->timestamps();
            $table->index(['doctor_id', 'visit_at']);
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('number', 24)->unique();
            $table->foreignId('visit_id')->nullable()->constrained();
            $table->foreignId('patient_id')->constrained();
            $table->foreignId('branch_id')->constrained();
            $table->foreignId('insurance_company_id')->nullable()->constrained();
            $table->unsignedInteger('subtotal');
            $table->unsignedInteger('discount')->default(0);
            $table->unsignedInteger('insurance_share')->default(0);
            $table->unsignedInteger('patient_share');
            // draft, issued, partially_paid, paid, cancelled  (cancelled must not count as revenue)
            $table->string('status', 16)->index();
            $table->timestamp('issued_at')->nullable();
            $table->timestamp('due_at')->nullable();
            $table->string('cancelled_reason')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users');
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->index(['branch_id', 'issued_at']);
        });

        Schema::create('invoice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_id')->constrained();
            $table->unsignedSmallInteger('qty');
            $table->unsignedInteger('unit_price');
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained();
            $table->integer('amount'); // piasters; negative = refund (trap)
            $table->string('method', 16); // cash, card, instapay, insurance
            $table->foreignId('received_by')->nullable()->constrained('users');
            $table->timestamp('paid_at');
            $table->timestamps();
            $table->index('paid_at');
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained();
            $table->string('action', 64); // patient.view, invoice.cancel
            $table->string('subject_type', 64);
            $table->unsignedBigInteger('subject_id');
            $table->string('ip', 45)->nullable();
            $table->timestamp('at');
            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        foreach (['audit_logs', 'payments', 'invoice_items', 'invoices', 'visits', 'services', 'appointments',
            'patients', 'insurance_companies', 'clinic_holidays', 'doctor_leaves', 'doctor_schedules', 'doctors'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('users', fn (Blueprint $table) => $table->dropForeign(['branch_id']));
        Schema::dropIfExists('branches');
    }
};
