<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The unique (institution, test, student, started_at) index made a second
 * attempt started within the same second fail with a database error. Duplicate
 * starts are now prevented by locking the student row in TestAttemptService,
 * so the index becomes a plain lookup index. No data is changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('test_attempts', function (Blueprint $table) {
            $table->index(['institution_id', 'test_id', 'student_id'], 'test_attempts_student_test_index');
            $table->dropUnique('test_attempts_student_started_unique');
        });
    }

    public function down(): void
    {
        Schema::table('test_attempts', function (Blueprint $table) {
            $table->unique(['institution_id', 'test_id', 'student_id', 'started_at'], 'test_attempts_student_started_unique');
            $table->dropIndex('test_attempts_student_test_index');
        });
    }
};
