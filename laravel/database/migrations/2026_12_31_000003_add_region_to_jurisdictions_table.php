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
        Schema::table('jurisdictions', function (Blueprint $table) {
            $table->string('region')->nullable()->after('province');
            $table->index(['region', 'type']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('jurisdictions', function (Blueprint $table) {
            $table->dropIndex(['region', 'type']);
            $table->dropColumn('region');
        });
    }
};
