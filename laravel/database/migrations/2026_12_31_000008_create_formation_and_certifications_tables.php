<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('formation_programs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('jurisdiction_id');
            $table->string('title', 180);
            $table->string('code', 40)->nullable();
            $table->string('type', 40)->default('course'); // certification_program | course | workshop | retreat | continuing_ed
            $table->string('category', 80)->nullable();
            $table->text('description')->nullable();
            $table->decimal('credit_hours', 5, 2)->nullable();
            $table->unsignedSmallInteger('validity_months')->nullable();
            $table->string('grants_certification_name', 160)->nullable();
            $table->string('default_location', 180)->nullable();
            $table->string('sponsoring_office', 160)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->foreign('jurisdiction_id')->references('id')->on('jurisdictions')->onDelete('cascade');
            $table->index(['jurisdiction_id', 'type']);
        });

        Schema::create('formation_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('jurisdiction_id');
            $table->uuid('formation_program_id');
            $table->string('title', 180);
            $table->timestamp('start_at');
            $table->timestamp('end_at')->nullable();
            $table->string('location', 180)->nullable();
            $table->string('instructor', 160)->nullable();
            $table->unsignedInteger('capacity')->nullable();
            $table->string('status', 30)->default('scheduled'); // scheduled | in_progress | completed | cancelled
            $table->foreignId('calendar_event_id')->nullable()->constrained('calendar_events')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->foreign('jurisdiction_id')->references('id')->on('jurisdictions')->onDelete('cascade');
            $table->foreign('formation_program_id')->references('id')->on('formation_programs')->onDelete('cascade');
            $table->index(['formation_program_id', 'start_at']);
        });

        Schema::create('formation_enrollments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('jurisdiction_id');
            $table->uuid('formation_program_id');
            $table->uuid('formation_session_id')->nullable();
            $table->uuid('contact_id');
            $table->string('status', 30)->default('registered'); // registered | attended | completed | withdrawn | no_show
            $table->date('enrolled_at')->nullable();
            $table->date('completed_at')->nullable();
            $table->decimal('hours_earned', 5, 2)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->foreign('jurisdiction_id')->references('id')->on('jurisdictions')->onDelete('cascade');
            $table->foreign('formation_program_id')->references('id')->on('formation_programs')->onDelete('cascade');
            $table->foreign('formation_session_id')->references('id')->on('formation_sessions')->nullOnDelete();
            $table->foreign('contact_id')->references('id')->on('contacts')->onDelete('cascade');
            $table->index(['jurisdiction_id', 'contact_id']);
            $table->index(['formation_program_id', 'status']);
        });

        Schema::create('contact_certifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('jurisdiction_id');
            $table->uuid('contact_id');
            $table->uuid('formation_program_id')->nullable();
            $table->uuid('formation_enrollment_id')->nullable();
            $table->string('name', 180);
            $table->string('category', 80)->nullable();
            $table->string('issuing_body', 160)->nullable();
            $table->string('certificate_number', 80)->nullable();
            $table->date('issued_at');
            $table->date('expires_at')->nullable();
            $table->decimal('credit_hours', 5, 2)->nullable();
            $table->string('status', 30)->default('active'); // active | expired | revoked | pending_renewal
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->foreign('jurisdiction_id')->references('id')->on('jurisdictions')->onDelete('cascade');
            $table->foreign('contact_id')->references('id')->on('contacts')->onDelete('cascade');
            $table->foreign('formation_program_id')->references('id')->on('formation_programs')->nullOnDelete();
            $table->foreign('formation_enrollment_id')->references('id')->on('formation_enrollments')->nullOnDelete();
            $table->index(['jurisdiction_id', 'contact_id']);
            $table->index(['jurisdiction_id', 'expires_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('contact_certifications');
        Schema::dropIfExists('formation_enrollments');
        Schema::dropIfExists('formation_sessions');
        Schema::dropIfExists('formation_programs');
    }
};
