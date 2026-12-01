<?php

namespace Tests\Feature;

use App\Models\EduTest;
use App\Models\Group;
use App\Models\Institution;
use App\Models\Question;
use App\Models\StudentEnrollment;
use App\Models\Subject;
use App\Models\User;
use App\Services\TestAttemptService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_reports_institution_totals_and_ignores_other_institutions(): void
    {
        $institution = Institution::factory()->onPlan(['name' => 'Pro', 'max_students' => 50])->create();
        $admin = User::factory()->admin($institution)->create();
        $teacher = User::factory()->teacher($institution)->create();
        $subject = Subject::factory()->create(['institution_id' => $institution->id]);
        $group = Group::factory()->create(['institution_id' => $institution->id]);
        $question = Question::factory()->withOptions()->create(['subject_id' => $subject->id, 'created_by' => $teacher->id]);
        $test = EduTest::factory()->published()->create(['subject_id' => $subject->id, 'created_by' => $teacher->id, 'question_count' => 1]);
        $test->questions()->attach($question->id, ['position' => 1, 'institution_id' => $institution->id]);
        $test->assignments()->create(['institution_id' => $institution->id, 'group_id' => $group->id]);
        EduTest::factory()->create(['subject_id' => $subject->id, 'created_by' => $teacher->id]);

        $engine = app(TestAttemptService::class);
        foreach ([true, false] as $answersCorrectly) {
            $student = User::factory()->student($institution)->create();
            StudentEnrollment::query()->create(['institution_id' => $institution->id, 'student_id' => $student->id, 'group_id' => $group->id, 'academic_year_id' => $group->academic_year_id]);
            $this->actingAs($student);
            $attempt = $engine->start($test, $student);
            if ($answersCorrectly) {
                $engine->autosave($attempt, $question->id, [$question->options->firstWhere('is_correct', true)->id], 'k');
            }
            $engine->submit($attempt);
            $this->app['auth']->forgetGuards();
        }

        $other = Institution::factory()->create();
        User::factory()->student($other)->create();
        User::factory()->teacher($other)->create();
        Group::factory()->create(['institution_id' => $other->id]);

        DB::enableQueryLog();
        $response = $this->actingAs($admin)->getJson('/api/v1/admin/dashboard')->assertOk();
        $queries = count(DB::getQueryLog());

        $response
            ->assertJsonPath('data.students', 2)
            ->assertJsonPath('data.teachers', 1)
            ->assertJsonPath('data.groups', 1)
            ->assertJsonPath('data.subjects', 1)
            ->assertJsonPath('data.tests', ['total' => 2, 'published' => 1])
            ->assertJsonPath('data.active_attempts', 0)
            ->assertJsonPath('data.results_30_days', 2)
            ->assertJsonPath('data.average_percentage_30_days', 50)
            ->assertJsonPath('data.daily', [['day' => now()->toDateString(), 'results' => 2, 'average_percentage' => 50]])
            ->assertJsonPath('data.subscription.status', 'active')
            ->assertJsonPath('data.subscription.plan.name', 'Pro')
            ->assertJsonPath('data.usage.plan.name', 'Pro')
            ->assertJsonPath('data.usage.limits.students', ['used' => 2, 'limit' => 50])
            ->assertJsonPath('data.usage.limits.teachers', ['used' => 1, 'limit' => null])
            ->assertJsonPath('data.usage.limits.groups', ['used' => 1, 'limit' => null])
            ->assertJsonPath('data.usage.limits.tests', ['used' => 2, 'limit' => null]);

        $this->assertLessThanOrEqual(14, $queries, "Dashboard ran $queries queries.");
    }
}
