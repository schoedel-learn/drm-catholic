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
        Schema::table('forms', function (Blueprint $table) {
            $table->boolean('requires_review')->default(false)->after('is_active');
        });

        Schema::table('form_submissions', function (Blueprint $table) {
            $table->string('review_status', 20)->default('applied')->after('ip_address');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('form_submissions', function (Blueprint $table) {
            $table->dropColumn('review_status');
        });

        Schema::table('forms', function (Blueprint $table) {
            $table->dropColumn('requires_review');
        });
    }
};
