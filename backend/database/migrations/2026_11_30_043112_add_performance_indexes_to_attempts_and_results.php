<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indexes for the hottest unindexed filters:
 * - `attempts:finalize-expired` runs every minute across all tenants on (status, expires_at);
 * - dashboards and reports filter results by tenant and a created_at window.
 * No data is changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('test_attempts', function (Blueprint $table) {
            $table->index(['status', 'expires_at'], 'test_attempts_status_expires_index');
        });

        Schema::table('results', function (Blueprint $table) {
            $table->index(['institution_id', 'created_at'], 'results_institution_created_index');
        });
    }

    public function down(): void
    {
        Schema::table('test_attempts', function (Blueprint $table) {
            $table->dropIndex('test_attempts_status_expires_index');
        });

        Schema::table('results', function (Blueprint $table) {
            $table->dropIndex('results_institution_created_index');
        });
    }
};
