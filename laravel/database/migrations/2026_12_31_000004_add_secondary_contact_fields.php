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
        Schema::table('contacts', function (Blueprint $table) {
            $table->string('secondary_email')->nullable()->after('email');
            $table->string('secondary_phone')->nullable()->after('phone');
        });

        Schema::table('organizations', function (Blueprint $table) {
            $table->string('secondary_email')->nullable()->after('email');
            $table->string('secondary_phone')->nullable()->after('phone');
        });

        Schema::table('jurisdictions', function (Blueprint $table) {
            $table->string('secondary_email')->nullable()->after('email');
            $table->string('secondary_phone')->nullable()->after('phone');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->dropColumn(['secondary_email', 'secondary_phone']);
        });

        Schema::table('organizations', function (Blueprint $table) {
            $table->dropColumn(['secondary_email', 'secondary_phone']);
        });

        Schema::table('jurisdictions', function (Blueprint $table) {
            $table->dropColumn(['secondary_email', 'secondary_phone']);
        });
    }
};
