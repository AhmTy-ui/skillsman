<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_categories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('parent_id')->nullable()->constrained('service_categories')->nullOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestampsTz();
        });

        Schema::create('provider_profiles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('provider_type', 20);
            $table->string('public_name');
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('years_experience')->nullable();
            $table->string('verification_status', 40)->default('draft');
            $table->timestampTz('verification_expires_at')->nullable();
            $table->boolean('is_published')->default(false);
            $table->decimal('average_rating', 3, 2)->nullable();
            $table->unsignedInteger('review_count')->default(0);
            $table->timestampsTz();
            $table->index(['is_published', 'verification_status']);
        });

        Schema::create('provider_services', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('provider_id')->constrained('provider_profiles')->cascadeOnDelete();
            $table->foreignUuid('category_id')->constrained('service_categories');
            $table->string('service_name');
            $table->text('description')->nullable();
            $table->string('pricing_mode', 30);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->index(['category_id', 'is_active']);
        });

        Schema::create('provider_service_areas', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('provider_id')->constrained('provider_profiles')->cascadeOnDelete();
            $table->string('lga', 80);
            $table->string('town_or_area', 120)->nullable();
            $table->decimal('travel_radius_km', 6, 1)->nullable();
            $table->timestampsTz();
            $table->index(['lga', 'town_or_area']);
            $table->index('provider_id');
        });

        Schema::create('provider_availability', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('provider_id')->constrained('provider_profiles')->cascadeOnDelete();
            $table->unsignedSmallInteger('weekday');
            $table->time('start_time');
            $table->time('end_time');
            $table->boolean('is_available')->default(true);
            $table->timestampsTz();
        });

        Schema::create('verification_submissions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('provider_id')->constrained('provider_profiles')->cascadeOnDelete();
            $table->foreignUuid('submitted_by')->constrained('users');
            $table->string('status', 30)->default('draft')->index();
            $table->string('requested_level', 40);
            $table->string('granted_level', 40)->nullable();
            $table->foreignUuid('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('submitted_at')->nullable();
            $table->timestampTz('reviewed_at')->nullable();
            $table->string('reason_code', 60)->nullable();
            $table->json('checks_performed')->nullable();
            // Internal reviewer notes: never returned to the provider or public API.
            $table->text('reviewer_notes')->nullable();
            $table->text('provider_message')->nullable();
            $table->timestampTz('expires_at')->nullable();
            $table->timestampsTz();
        });

        Schema::create('verification_documents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('submission_id')->constrained('verification_submissions')->cascadeOnDelete();
            $table->string('document_type', 40);
            $table->string('object_key')->unique();
            $table->string('original_filename', 255)->nullable();
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('size_bytes');
            $table->timestampTz('uploaded_at');
            $table->timestampTz('delete_after')->nullable();
            $table->timestampTz('deleted_at')->nullable();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE provider_availability ADD CONSTRAINT provider_availability_weekday_check CHECK (weekday BETWEEN 0 AND 6)');
            DB::statement('ALTER TABLE provider_availability ADD CONSTRAINT provider_availability_time_check CHECK (end_time > start_time)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('verification_documents');
        Schema::dropIfExists('verification_submissions');
        Schema::dropIfExists('provider_availability');
        Schema::dropIfExists('provider_service_areas');
        Schema::dropIfExists('provider_services');
        Schema::dropIfExists('provider_profiles');
        Schema::dropIfExists('service_categories');
    }
};
