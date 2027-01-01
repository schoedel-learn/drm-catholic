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
        Schema::create('saved_views', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('jurisdiction_id');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('entity_type', 40); // contact | organization | clergy
            $table->string('name', 120);
            $table->jsonb('filters');
            $table->boolean('is_shared')->default(true);
            $table->timestamps();

            $table->foreign('jurisdiction_id')->references('id')->on('jurisdictions')->onDelete('cascade');
            $table->index(['jurisdiction_id', 'entity_type']);
        });

        Schema::create('groups', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('jurisdiction_id');
            $table->string('name', 160);
            $table->string('slug', 160);
            $table->string('type', 40)->default('committee'); // deanery | council | committee | board | ministry_list | cohort
            $table->text('description')->nullable();
            $table->string('color', 24)->default('indigo');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->foreign('jurisdiction_id')->references('id')->on('jurisdictions')->onDelete('cascade');
            $table->unique(['jurisdiction_id', 'slug']);
            $table->index(['jurisdiction_id', 'type']);
        });

        Schema::create('group_memberships', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->string('member_type', 80); // Contact::class | Organization::class
            $table->uuid('member_id');
            $table->string('role', 120)->nullable();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->foreign('group_id')->references('id')->on('groups')->onDelete('cascade');
            $table->unique(['group_id', 'member_type', 'member_id']);
            $table->index(['member_type', 'member_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('group_memberships');
        Schema::dropIfExists('groups');
        Schema::dropIfExists('saved_views');
    }
};
