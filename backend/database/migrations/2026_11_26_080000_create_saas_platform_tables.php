<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('institutions', function (Blueprint $table) {
            $table->string('email')->nullable()->after('code');
            $table->string('phone', 32)->nullable()->after('email');
            $table->string('address')->nullable()->after('phone');
            $table->string('timezone')->default('Asia/Tashkent')->after('address');
            $table->string('locale', 8)->default('uz')->after('timezone');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('last_login_at')->nullable()->after('status');
        });

        Schema::create('subscription_plans', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code')->unique();
            $table->decimal('price', 12, 2)->default(0);
            $table->string('currency', 3)->default('UZS');
            $table->string('billing_period')->default('monthly');
            $table->unsignedInteger('max_students')->nullable();
            $table->unsignedInteger('max_teachers')->nullable();
            $table->unsignedInteger('max_tests')->nullable();
            $table->json('features')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subscription_plan_id')->constrained()->restrictOnDelete();
            $table->string('status')->default('active');
            $table->date('starts_at');
            $table->date('ends_at')->nullable();
            $table->timestamps();
            $table->index(['institution_id', 'status']);
        });

        Schema::create('institution_domains', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('domain')->unique();
            $table->boolean('is_primary')->default(false);
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
        });

        Schema::create('platform_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->json('value')->nullable();
            $table->timestamps();
        });

        Schema::table('questions', function (Blueprint $table) {
            $table->unsignedInteger('points')->default(1)->after('difficulty');
        });

        Schema::table('tests', function (Blueprint $table) {
            $table->text('description')->nullable()->after('title');
            $table->unsignedInteger('pass_percentage')->default(60)->after('attempt_limit');
            $table->boolean('show_results')->default(true)->after('randomize_options');
            $table->timestamp('published_at')->nullable()->after('status');
        });

        Schema::table('test_attempts', function (Blueprint $table) {
            $table->string('ip_address', 45)->nullable()->after('status');
            $table->string('user_agent')->nullable()->after('ip_address');
            $table->timestamp('last_activity_at')->nullable()->after('user_agent');
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');

        Schema::table('test_attempts', function (Blueprint $table) {
            $table->dropColumn(['ip_address', 'user_agent', 'last_activity_at']);
        });

        Schema::table('tests', function (Blueprint $table) {
            $table->dropColumn(['description', 'pass_percentage', 'show_results', 'published_at']);
        });

        Schema::table('questions', function (Blueprint $table) {
            $table->dropColumn('points');
        });

        Schema::dropIfExists('platform_settings');
        Schema::dropIfExists('institution_domains');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('subscription_plans');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('last_login_at');
        });

        Schema::table('institutions', function (Blueprint $table) {
            $table->dropColumn(['email', 'phone', 'address', 'timezone', 'locale']);
        });
    }
};
