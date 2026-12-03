<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('customer_id')->constrained('users');
            $table->foreignUuid('category_id')->constrained('service_categories');
            $table->string('title', 150);
            $table->text('description');
            $table->string('lga', 80);
            $table->string('area_text', 150)->nullable();
            // Encrypted at application level; only shared with the confirmed provider.
            $table->text('exact_address_encrypted')->nullable();
            $table->text('access_notes')->nullable();
            $table->timestampTz('preferred_start_at')->nullable();
            $table->timestampTz('preferred_end_at')->nullable();
            $table->string('status', 20)->default('open');
            $table->timestampsTz();
            $table->index(['customer_id', 'status']);
            $table->index(['category_id', 'lga', 'created_at']);
        });

        Schema::create('service_request_providers', function (Blueprint $table) {
            $table->foreignUuid('request_id')->constrained('service_requests')->cascadeOnDelete();
            $table->foreignUuid('provider_id')->constrained('provider_profiles')->cascadeOnDelete();
            $table->string('delivery_status', 20)->default('sent');
            $table->timestampTz('sent_at');
            $table->timestampTz('responded_at')->nullable();
            $table->string('decline_reason', 60)->nullable();
            $table->primary(['request_id', 'provider_id']);
            $table->index(['provider_id', 'delivery_status']);
        });

        Schema::create('quotes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('request_id')->constrained('service_requests')->cascadeOnDelete();
            $table->foreignUuid('provider_id')->constrained('provider_profiles');
            $table->unsignedInteger('version');
            $table->string('status', 20);
            $table->unsignedBigInteger('labour_amount_kobo');
            $table->unsignedBigInteger('materials_amount_kobo')->nullable();
            $table->unsignedBigInteger('transport_amount_kobo')->nullable();
            $table->unsignedBigInteger('inspection_amount_kobo')->nullable();
            $table->unsignedBigInteger('total_amount_kobo');
            $table->char('currency', 3)->default('NGN');
            $table->text('scope');
            $table->text('exclusions')->nullable();
            $table->boolean('materials_estimated')->default(false);
            $table->string('proposed_schedule', 200)->nullable();
            $table->timestampTz('valid_until');
            $table->timestampsTz();
            $table->unique(['request_id', 'provider_id', 'version']);
            $table->index(['request_id', 'status']);
        });

        Schema::create('bookings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // Unique: at most one booking per service request, even under concurrent acceptance.
            $table->foreignUuid('request_id')->unique()->constrained('service_requests');
            $table->foreignUuid('customer_id')->constrained('users');
            $table->foreignUuid('provider_id')->constrained('provider_profiles');
            $table->foreignUuid('accepted_quote_id')->constrained('quotes');
            $table->string('status', 30)->default('accepted');
            $table->timestampTz('scheduled_for')->nullable();
            $table->unsignedBigInteger('accepted_total_kobo');
            $table->char('currency', 3)->default('NGN');
            $table->json('accepted_scope_snapshot');
            $table->timestampTz('completed_at')->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->timestampsTz();
            $table->index(['customer_id', 'status']);
            $table->index(['provider_id', 'status']);
            $table->index('scheduled_for');
        });

        Schema::create('booking_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('booking_id')->constrained('bookings')->cascadeOnDelete();
            $table->foreignUuid('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event_type', 60);
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30)->nullable();
            $table->json('details')->nullable();
            $table->timestampTz('created_at');
            $table->index(['booking_id', 'created_at']);
        });

        Schema::create('booking_change_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('booking_id')->constrained('bookings')->cascadeOnDelete();
            $table->foreignUuid('requested_by')->constrained('users');
            $table->text('description');
            $table->unsignedBigInteger('additional_amount_kobo')->default(0);
            $table->string('status', 20)->default('pending');
            $table->foreignUuid('responded_by')->nullable()->constrained('users');
            $table->timestampTz('responded_at')->nullable();
            $table->timestampsTz();
        });

        Schema::create('booking_attachments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('booking_id')->constrained('bookings')->cascadeOnDelete();
            $table->foreignUuid('uploaded_by')->constrained('users');
            $table->string('object_key')->unique();
            $table->string('purpose', 40);
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('size_bytes');
            $table->timestampTz('created_at');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE bookings ALTER COLUMN accepted_scope_snapshot TYPE jsonb USING accepted_scope_snapshot::jsonb');
            DB::statement('ALTER TABLE booking_events ALTER COLUMN details TYPE jsonb USING details::jsonb');
            DB::statement('ALTER TABLE quotes ADD CONSTRAINT quotes_total_positive CHECK (total_amount_kobo > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_attachments');
        Schema::dropIfExists('booking_change_requests');
        Schema::dropIfExists('booking_events');
        Schema::dropIfExists('bookings');
        Schema::dropIfExists('quotes');
        Schema::dropIfExists('service_request_providers');
        Schema::dropIfExists('service_requests');
    }
};
