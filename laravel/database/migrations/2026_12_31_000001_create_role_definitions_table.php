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
        Schema::create('role_definitions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('jurisdiction_id')->nullable(); // Null = global system standard role

            $table->string('slug');
            $table->string('common_name');
            $table->string('canonical_name')->nullable();
            $table->string('canon_reference')->nullable();

            $table->unsignedTinyInteger('tier')->nullable();
            $table->unsignedSmallInteger('importance_rank')->nullable();
            $table->string('category'); // governance, clergy_tribunal, consultative, administration, pastoral, dual_org
            $table->enum('scope', ['diocesan', 'dual_org'])->default('diocesan');

            $table->string('parent_office')->nullable();
            $table->string('typical_affiliated_org')->nullable();
            $table->text('description')->nullable();
            $table->json('aliases')->nullable();

            $table->boolean('is_system')->default(false);
            $table->boolean('is_active')->default(true);

            $table->timestamps();

            $table->foreign('jurisdiction_id')->references('id')->on('jurisdictions')->onDelete('cascade');

            $table->unique(['jurisdiction_id', 'slug']);
            $table->index(['slug']);
            $table->index(['scope', 'is_active']);
            $table->index(['category', 'importance_rank']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('role_definitions');
    }
};
