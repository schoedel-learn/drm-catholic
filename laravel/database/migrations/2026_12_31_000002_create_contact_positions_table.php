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
        Schema::create('contact_positions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('contact_id');
            $table->uuid('organization_id');
            $table->uuid('role_definition_id')->nullable();

            // Local display title used by this specific diocese (rolls up to roleDefinition.common_name)
            $table->string('local_title')->nullable();

            // Dates
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable(); // Null = current position

            // Role flags
            $table->boolean('is_primary')->default(false);
            $table->boolean('is_liaison')->default(false); // Marks cross-entity link for dual-org roles

            // Status
            $table->enum('status', ['active', 'pending', 'completed', 'revoked'])->default('active');
            $table->text('notes')->nullable();

            $table->timestamps();

            $table->foreign('contact_id')->references('id')->on('contacts')->onDelete('cascade');
            $table->foreign('organization_id')->references('id')->on('organizations')->onDelete('cascade');
            $table->foreign('role_definition_id')->references('id')->on('role_definitions')->onDelete('set null');

            $table->index(['contact_id', 'status']);
            $table->index(['organization_id', 'status']);
            $table->index(['role_definition_id', 'status']);
            $table->index(['end_date', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('contact_positions');
    }
};
