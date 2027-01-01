<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->index(['owner_jurisdiction_id', 'last_name', 'first_name'], 'contacts_tenant_name_idx');
            $table->index(['owner_jurisdiction_id', 'email'], 'contacts_tenant_email_idx');
        });

        Schema::table('organizations', function (Blueprint $table) {
            $table->index(['jurisdiction_id', 'name'], 'organizations_tenant_name_idx');
        });

        Schema::table('calendar_events', function (Blueprint $table) {
            $table->index(['jurisdiction_id', 'start_at'], 'calendar_events_tenant_start_idx');
        });

        Schema::table('formation_enrollments', function (Blueprint $table) {
            $table->index(['formation_program_id', 'contact_id'], 'formation_enrollments_program_contact_idx');
        });
    }

    public function down(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->dropIndex('contacts_tenant_name_idx');
            $table->dropIndex('contacts_tenant_email_idx');
        });

        Schema::table('organizations', function (Blueprint $table) {
            $table->dropIndex('organizations_tenant_name_idx');
        });

        Schema::table('calendar_events', function (Blueprint $table) {
            $table->dropIndex('calendar_events_tenant_start_idx');
        });

        Schema::table('formation_enrollments', function (Blueprint $table) {
            $table->dropIndex('formation_enrollments_program_contact_idx');
        });
    }
};
