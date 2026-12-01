<?php

/**
 * Load-test data for a production container (no Faker, no sample seeder):
 * one institution with a group, a teacher, N students and a published
 * 10-question test assigned to the group. Prints the k6 input as JSON.
 *
 * Usage inside the api container: php seed.php <students>
 */

use App\Enums\UserRole;
use App\Models\AcademicYear;
use App\Models\Direction;
use App\Models\EduTest;
use App\Models\Group;
use App\Models\Institution;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\Subject;
use App\Models\SubscriptionPlan;
use App\Models\TeacherAssignment;
use App\Services\MemberService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$studentCount = max(1, (int) ($argv[1] ?? 200));
$password = 'Load2026secret';
$members = app(MemberService::class);

$payload = DB::transaction(function () use ($studentCount, $password, $members) {
    $institution = Institution::query()->create(['name' => 'Load Test Academy', 'code' => 'LOAD', 'status' => 'active']);
    $institution->settings()->create(['settings' => []]);
    $institution->subscriptions()->create([
        'subscription_plan_id' => SubscriptionPlan::query()->orderByRaw('max_students IS NULL DESC')->orderByDesc('max_students')->value('id'),
        'status' => 'active',
        'starts_at' => now()->subDay()->toDateString(),
    ]);

    $year = AcademicYear::query()->create(['institution_id' => $institution->id, 'name' => 'Load year', 'starts_at' => now()->subMonth(), 'ends_at' => now()->addYear(), 'is_current' => true]);
    $direction = Direction::query()->create(['institution_id' => $institution->id, 'name' => 'Load direction', 'code' => 'LOADDIR']);
    $subject = Subject::query()->create(['institution_id' => $institution->id, 'name' => 'Load subject', 'code' => 'LOADSUB']);
    $direction->subjects()->attach($subject->id, ['institution_id' => $institution->id]);
    $group = Group::query()->create(['institution_id' => $institution->id, 'direction_id' => $direction->id, 'academic_year_id' => $year->id, 'name' => 'L-1']);

    // One hash for everyone: the "hashed" cast keeps an already hashed value.
    $hash = Hash::make($password);
    $teacher = $members->createWithoutLimitCheck($institution->id, UserRole::Teacher, ['name' => 'Load Teacher', 'email' => 'teacher@load.test', 'password' => $hash]);
    TeacherAssignment::query()->create(['institution_id' => $institution->id, 'teacher_id' => $teacher->id, 'subject_id' => $subject->id, 'group_id' => $group->id]);

    $students = [];
    for ($i = 1; $i <= $studentCount; $i++) {
        $number = sprintf('LD%06d', $i);
        $members->createWithoutLimitCheck($institution->id, UserRole::Student, [
            'name' => "Load Student {$i}", 'email' => "student{$i}@load.test", 'student_number' => $number, 'password' => $hash, 'group_id' => $group->id,
        ]);
        $students[] = $number;
    }

    $test = EduTest::query()->create([
        'institution_id' => $institution->id, 'subject_id' => $subject->id, 'created_by' => $teacher->id,
        'title' => 'Load test', 'type' => 'weekly', 'question_count' => 10, 'duration_minutes' => 60, 'attempt_limit' => 1,
        'pass_percentage' => 60, 'status' => 'published', 'published_at' => now(),
        'randomize_questions' => true, 'randomize_options' => true, 'show_results' => true,
    ]);

    foreach (range(1, 10) as $position) {
        $question = Question::query()->create([
            'institution_id' => $institution->id, 'subject_id' => $subject->id, 'created_by' => $teacher->id,
            'prompt' => "{$position} + {$position} = ?", 'type' => 'single_choice', 'difficulty' => 'medium', 'points' => 1,
        ]);
        foreach ([2 * $position, 2 * $position + 1, 2 * $position - 1, 0] as $index => $answer) {
            QuestionOption::query()->create(['institution_id' => $institution->id, 'question_id' => $question->id, 'text' => (string) $answer, 'is_correct' => $index === 0, 'position' => $index + 1]);
        }
        $test->questions()->attach($question->id, ['position' => $position, 'institution_id' => $institution->id]);
    }

    $test->assignments()->create(['institution_id' => $institution->id, 'group_id' => $group->id]);

    return ['test_id' => $test->id, 'password' => $password, 'students' => $students];
});

echo json_encode($payload), PHP_EOL;
