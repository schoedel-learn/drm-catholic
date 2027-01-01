<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('jurisdiction_id')->nullable()->constrained('jurisdictions')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('entity_type', 32); // contact | organization | clergy
            $table->string('source_type', 32); // csv | paste | pdf | api
            $table->string('filename')->nullable();
            $table->string('status', 32)->default('review'); // review | committed | failed
            $table->boolean('ai_used')->default(false);
            $table->json('column_mapping')->nullable();
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('ready_rows')->default(0);
            $table->unsignedInteger('duplicate_rows')->default(0);
            $table->unsignedInteger('imported_rows')->default(0);
            $table->timestamps();

            $table->index(['jurisdiction_id', 'status']);
        });

        Schema::create('import_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('jurisdiction_id')->nullable()->constrained('jurisdictions')->nullOnDelete();
            $table->foreignId('import_batch_id')->constrained('import_batches')->cascadeOnDelete();
            $table->unsignedInteger('row_number');
            $table->json('raw_data')->nullable();
            $table->json('mapped_data');
            $table->string('status', 32)->default('ready'); // ready | duplicate | needs_review | skipped | imported
            $table->string('duplicate_match_id', 64)->nullable();
            $table->json('issues')->nullable();
            $table->string('created_record_id', 64)->nullable();
            $table->timestamps();

            $table->index(['import_batch_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_rows');
        Schema::dropIfExists('import_batches');
    }
};
