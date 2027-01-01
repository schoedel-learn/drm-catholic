<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activities', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('jurisdiction_id')->nullable()->constrained('jurisdictions')->nullOnDelete();
            $table->string('subject_type');
            $table->string('subject_id', 36);
            $table->string('type', 32)->index();
            $table->string('title')->nullable();
            $table->text('body');
            $table->timestamp('occurred_at')->useCurrent()->index();
            $table->timestamp('due_at')->nullable()->index();
            $table->timestamp('completed_at')->nullable();
            $table->boolean('is_pinned')->default(false)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['subject_type', 'subject_id', 'occurred_at'], 'activities_subject_occurred_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activities');
    }
};
