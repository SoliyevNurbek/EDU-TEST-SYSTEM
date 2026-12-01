<?php

namespace Tests\Feature;

use App\Models\EduTest;
use App\Models\Group;
use App\Models\Institution;
use App\Models\Question;
use App\Models\StudentEnrollment;
use App\Models\Subject;
use App\Models\TeacherAssignment;
use App\Models\User;
use App\Services\TestAttemptService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PlatformAndTeacherDashboardTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private User $teacher;

    protected function setUp(): void
    {
        parent::setUp();

        $this->institution = Institution::factory()->create();
        $this->teacher = User::factory()->teacher($this->institution)->create();
        $subject = Subject::factory()->create(['institution_id' => $this->institution->id]);
        $group = Group::factory()->create(['institution_id' => $this->institution->id]);
        TeacherAssignment::query()->create(['institution_id' => $this->institution->id, 'teacher_id' => $this->teacher->id, 'subject_id' => $subject->id, 'group_id' => $group->id]);

        $question = Question::factory()->withOptions()->create(['subject_id' => $subject->id, 'created_by' => $this->teacher->id]);
        Question::factory()->withOptions()->create(['subject_id' => $subject->id, 'created_by' => $this->teacher->id]);
        $test = EduTest::factory()->published()->create(['subject_id' => $subject->id, 'created_by' => $this->teacher->id, 'question_count' => 1]);
        $test->questions()->attach($question->id, ['position' => 1, 'institution_id' => $this->institution->id]);
        $test->assignments()->create(['institution_id' => $this->institution->id, 'group_id' => $group->id]);
        EduTest::factory()->create(['subject_id' => $subject->id, 'created_by' => $this->teacher->id]);
        EduTest::factory()->published()->create(['subject_id' => $subject->id, 'created_by' => $this->teacher->id, 'starts_at' => now()->addDays(2), 'ends_at' => now()->addDays(3)]);

        $engine = app(TestAttemptService::class);
        foreach ([true, false] as $answersCorrectly) {
            $student = User::factory()->student($this->institution)->create();
            StudentEnrollment::query()->create(['institution_id' => $this->institution->id, 'student_id' => $student->id, 'group_id' => $group->id, 'academic_year_id' => $group->academic_year_id]);
            $this->actingAs($student);
            $attempt = $engine->start($test, $student);
            if ($answersCorrectly) {
                $engine->autosave($attempt, $question->id, [$question->options->firstWhere('is_correct', true)->id], 'k');
            }
            $engine->submit($attempt);
            $this->app['auth']->forgetGuards();
        }
    }

    public function test_superadmin_dashboard_counts_the_whole_platform(): void
    {
        $suspended = Institution::factory()->suspended()->create();
        $suspended->subscriptions()->update(['ends_at' => now()->addDays(10)->toDateString()]);
        User::factory()->admin($this->institution)->create();
        User::factory()->student($suspended)->create();
        $superadmin = User::factory()->superadmin()->create();

        DB::enableQueryLog();
        $response = $this->actingAs($superadmin)->getJson('/api/v1/superadmin/dashboard')->assertOk();
        $queries = count(DB::getQueryLog());

        $response
            ->assertJsonPath('data.institutions', ['total' => 2, 'active' => 1])
            ->assertJsonPath('data.users', ['superadmin' => 1, 'admin' => 1, 'teacher' => 1, 'student' => 3])
            ->assertJsonPath('data.subscriptions', ['active' => 2, 'expiring_30_days' => 1])
            ->assertJsonPath('data.tests', 3)
            ->assertJsonPath('data.attempts_today', 2)
            ->assertJsonPath('data.active_attempts', 0)
            ->assertJsonCount(2, 'data.recent_institutions');

        $this->assertLessThanOrEqual(8, $queries, "Superadmin dashboard ran $queries queries.");
    }

    public function test_teacher_dashboard_summarises_own_tests_and_results(): void
    {
        DB::enableQueryLog();
        $response = $this->actingAs($this->teacher)->getJson('/api/v1/teacher/dashboard')->assertOk();
        $queries = count(DB::getQueryLog());

        $response
            ->assertJsonPath('data.subjects', 1)
            ->assertJsonPath('data.groups', 1)
            ->assertJsonPath('data.questions', 2)
            ->assertJsonPath('data.tests', ['total' => 3, 'published' => 2, 'draft' => 1])
            ->assertJsonPath('data.active_attempts', 0)
            ->assertJsonPath('data.results', 2)
            ->assertJsonPath('data.average_percentage', 50)
            ->assertJsonCount(2, 'data.recent_results')
            ->assertJsonCount(1, 'data.upcoming_tests');

        $this->assertLessThanOrEqual(13, $queries, "Teacher dashboard ran $queries queries.");
    }
}
