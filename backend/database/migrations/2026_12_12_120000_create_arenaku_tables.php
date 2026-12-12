<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Skema inti ArenaKu.
 *
 * Anti double-booking ditegakkan database lewat kolom `slot_key` pada
 * booking_slots: slot aktif memiliki slot_key = "{field_id}|{date}|{hour}",
 * slot tidak aktif (booking batal/kedaluwarsa) memiliki slot_key = NULL.
 * Indeks UNIQUE pada slot_key bekerja sama di SQLite, MySQL, dan
 * PostgreSQL karena ketiganya mengizinkan banyak nilai NULL dalam indeks
 * unik, sehingga pendekatan ini portabel tanpa generated column khusus
 * MySQL atau partial index khusus SQLite/PostgreSQL.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('venues', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('address')->nullable();
            $table->string('whatsapp_admin', 20);
            $table->unsignedTinyInteger('dp_percent')->default(50);
            $table->unsignedSmallInteger('hold_minutes')->default(60);
            $table->string('timezone')->default('Asia/Jakarta');
            $table->timestamps();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('venue_id')->constrained()->cascadeOnDelete();
            $table->string('key');
            $table->text('value')->nullable();
            $table->timestamps();
            $table->unique(['venue_id', 'key']);
        });

        Schema::create('fields', function (Blueprint $table) {
            $table->id();
            $table->foreignId('venue_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('surface')->nullable();
            $table->boolean('is_active')->default(true);
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('operating_hours', function (Blueprint $table) {
            $table->id();
            $table->foreignId('field_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('day_of_week'); // 0=Minggu .. 6=Sabtu (konvensi Carbon)
            $table->unsignedTinyInteger('open_hour');   // jam mulai, mis. 8
            $table->unsignedTinyInteger('close_hour');  // jam tutup eksklusif, maks 24
            $table->timestamps();
            $table->unique(['field_id', 'day_of_week']);
        });

        Schema::create('price_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('field_id')->constrained()->cascadeOnDelete();
            $table->string('day_type'); // weekday | weekend
            $table->unsignedTinyInteger('start_hour');
            $table->unsignedTinyInteger('end_hour'); // eksklusif
            $table->unsignedInteger('price_per_hour'); // integer rupiah
            $table->timestamps();
            $table->index(['field_id', 'day_type']);
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('venue_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('phone_wa', 20); // format 62xxxxxxxxxx
            $table->string('note')->nullable();
            $table->softDeletes();
            $table->timestamps();
            $table->unique(['venue_id', 'phone_wa']);
        });

        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('venue_id')->constrained()->restrictOnDelete();
            $table->foreignId('field_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->string('code', 32)->unique();
            $table->date('date');
            $table->unsignedTinyInteger('start_hour');
            $table->unsignedTinyInteger('end_hour'); // eksklusif
            $table->unsignedInteger('total_amount'); // snapshot harga saat booking
            $table->unsignedInteger('dp_amount');
            $table->string('status')->default('hold'); // hold|confirmed|cancelled|expired|completed|no_show
            $table->dateTime('hold_expires_at')->nullable();
            $table->string('source')->default('public'); // public|admin|member
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note')->nullable();
            $table->timestamps();
            $table->index(['field_id', 'date']);
            $table->index(['status', 'hold_expires_at']);
        });

        Schema::create('booking_slots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->foreignId('field_id')->constrained()->restrictOnDelete();
            $table->date('date');
            $table->unsignedTinyInteger('hour_start');
            $table->boolean('active')->default(true);
            // Kunci unik slot aktif; NULL bila slot sudah dilepas.
            $table->string('slot_key', 64)->nullable()->unique();
            $table->timestamps();
            $table->index(['field_id', 'date']);
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->restrictOnDelete();
            $table->string('kind'); // dp|settlement|refund
            $table->unsignedInteger('amount');
            $table->string('method')->default('transfer'); // transfer|qris|cash
            $table->dateTime('paid_at');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('booking_id');
        });

        Schema::create('members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('venue_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->string('team_name');
            $table->string('tier')->nullable();
            $table->date('active_from');
            $table->date('active_until');
            $table->timestamps();
        });

        Schema::create('member_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained()->cascadeOnDelete();
            $table->foreignId('field_id')->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('day_of_week');
            $table->unsignedTinyInteger('start_hour');
            $table->unsignedTinyInteger('end_hour');
            $table->date('valid_from');
            $table->date('valid_until');
            $table->timestamps();
            $table->index(['field_id', 'day_of_week']);
        });

        Schema::create('slot_blocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('field_id')->constrained()->restrictOnDelete();
            $table->date('date');
            $table->unsignedTinyInteger('start_hour');
            $table->unsignedTinyInteger('end_hour');
            $table->string('reason')->default('maintenance'); // maintenance|event
            $table->string('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['field_id', 'date']);
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('venue_id')->nullable()->constrained()->nullOnDelete();
            $table->string('actor')->nullable(); // nama/email pelaku atau 'public'/'system'
            $table->string('action');
            $table->string('entity');
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->dateTime('created_at')->useCurrent();
            $table->index(['entity', 'entity_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('slot_blocks');
        Schema::dropIfExists('member_schedules');
        Schema::dropIfExists('members');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('booking_slots');
        Schema::dropIfExists('bookings');
        Schema::dropIfExists('customers');
        Schema::dropIfExists('price_rules');
        Schema::dropIfExists('operating_hours');
        Schema::dropIfExists('fields');
        Schema::dropIfExists('settings');
        Schema::dropIfExists('venues');
    }
};
