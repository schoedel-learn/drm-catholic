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
        Schema::create('verification_flags', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('jurisdiction_id')->nullable();

            $table->string('subject_type'); // jurisdiction | organization | contact | contact_position
            $table->uuid('subject_id');
            $table->string('subject_label')->nullable();

            $table->string('field_name');
            $table->text('current_value')->nullable();
            $table->text('suggested_value')->nullable();

            $table->string('source_url')->nullable();
            $table->text('evidence_snippet')->nullable();
            $table->unsignedTinyInteger('confidence')->default(0); // 0-100
            $table->string('content_hash')->nullable();

            $table->enum('status', ['pending', 'approved', 'dismissed'])->default('pending');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();

            $table->timestamps();

            $table->foreign('jurisdiction_id')->references('id')->on('jurisdictions')->onDelete('cascade');

            $table->index(['status', 'created_at']);
            $table->index(['subject_type', 'subject_id']);
            $table->index(['jurisdiction_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('verification_flags');
    }
};
