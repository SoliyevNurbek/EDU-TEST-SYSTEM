<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive: timestamps that make scheduled test notifications idempotent
 * (each reminder is sent at most once per test).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tests', function (Blueprint $table) {
            $table->timestamp('upcoming_notified_at')->nullable()->after('published_at');
            $table->timestamp('opened_notified_at')->nullable()->after('upcoming_notified_at');
            $table->timestamp('deadline_notified_at')->nullable()->after('opened_notified_at');
        });
    }

    public function down(): void
    {
        Schema::table('tests', function (Blueprint $table) {
            $table->dropColumn(['upcoming_notified_at', 'opened_notified_at', 'deadline_notified_at']);
        });
    }
};
