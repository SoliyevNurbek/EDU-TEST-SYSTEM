<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive only: plan limits for groups and storage, and size tracking for
 * question images so storage usage can be enforced per institution.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscription_plans', function (Blueprint $table) {
            $table->unsignedInteger('max_groups')->nullable()->after('max_teachers');
            $table->unsignedInteger('storage_limit_mb')->nullable()->after('max_tests');
        });

        Schema::table('questions', function (Blueprint $table) {
            $table->unsignedBigInteger('image_size')->nullable()->after('image_path');
        });

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->index(['status', 'ends_at']);
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropIndex(['status', 'ends_at']);
        });

        Schema::table('questions', function (Blueprint $table) {
            $table->dropColumn('image_size');
        });

        Schema::table('subscription_plans', function (Blueprint $table) {
            $table->dropColumn(['max_groups', 'storage_limit_mb']);
        });
    }
};
