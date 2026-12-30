<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('calendar_events', function (Blueprint $table) {
            $table->uuid('jurisdiction_id')->nullable()->after('id');
            $table->foreign('jurisdiction_id')->references('id')->on('jurisdictions')->cascadeOnDelete();
            $table->index('jurisdiction_id');
        });
    }

    public function down(): void
    {
        Schema::table('calendar_events', function (Blueprint $table) {
            $table->dropForeign(['jurisdiction_id']);
            $table->dropIndex(['jurisdiction_id']);
            $table->dropColumn('jurisdiction_id');
        });
    }
};
