<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reviews', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('booking_id')->constrained('bookings')->cascadeOnDelete();
            $table->foreignUuid('reviewer_id')->constrained('users');
            $table->foreignUuid('reviewee_user_id')->constrained('users');
            $table->unsignedSmallInteger('rating');
            $table->text('comment')->nullable();
            $table->string('status', 20)->default('published');
            $table->timestampsTz();
            $table->unique(['booking_id', 'reviewer_id']);
            $table->index(['reviewee_user_id', 'status']);
        });

        Schema::create('reports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('reporter_id')->constrained('users');
            $table->foreignUuid('reported_user_id')->nullable()->constrained('users');
            $table->foreignUuid('booking_id')->nullable()->constrained('bookings');
            $table->string('reason_code', 40);
            $table->text('description');
            $table->string('status', 20)->default('open')->index();
            $table->foreignUuid('assigned_to')->nullable()->constrained('users');
            $table->string('resolution_code', 40)->nullable();
            $table->text('resolution_notes')->nullable();
            $table->timestampTz('resolved_at')->nullable();
            $table->timestampsTz();
        });

        Schema::create('disputes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('booking_id')->unique()->constrained('bookings');
            $table->foreignUuid('opened_by')->constrained('users');
            $table->string('reason_code', 40);
            $table->text('description');
            $table->string('status', 20)->default('open')->index();
            $table->string('booking_status_before', 30);
            $table->string('resolution_code', 40)->nullable();
            $table->text('resolution_notes')->nullable();
            $table->foreignUuid('assigned_to')->nullable()->constrained('users');
            $table->timestampTz('resolved_at')->nullable();
            $table->timestampsTz();
        });

        Schema::create('payment_records', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('booking_id')->constrained('bookings');
            $table->foreignUuid('payer_id')->constrained('users');
            $table->string('provider_name', 30);
            $table->string('provider_reference', 120)->unique();
            $table->unsignedBigInteger('amount_kobo');
            $table->char('currency', 3)->default('NGN');
            $table->string('status', 20)->default('initialized');
            $table->timestampTz('verified_at')->nullable();
            $table->timestampsTz();
        });

        Schema::create('payment_webhook_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('provider_name', 30);
            $table->string('provider_event_id', 191);
            $table->string('event_type', 80)->nullable();
            $table->boolean('signature_valid');
            $table->string('payload_hash', 64);
            $table->string('processing_status', 20)->default('received');
            $table->timestampTz('processed_at')->nullable();
            $table->timestampTz('created_at');
            $table->unique(['provider_name', 'provider_event_id']);
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->uuidMorphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE reviews ADD CONSTRAINT reviews_rating_check CHECK (rating BETWEEN 1 AND 5)');
            DB::statement('ALTER TABLE payment_records ADD CONSTRAINT payment_amount_positive CHECK (amount_kobo > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('payment_webhook_events');
        Schema::dropIfExists('payment_records');
        Schema::dropIfExists('disputes');
        Schema::dropIfExists('reports');
        Schema::dropIfExists('reviews');
    }
};
