<?php

namespace Tests\Feature\Api;

use App\Models\EduTest;
use App\Models\Group;
use App\Models\Institution;
use App\Models\Question;
use App\Models\StudentEnrollment;
use App\Models\Subject;
use App\Models\TeacherAssignment;
use App\Models\TestAttempt;
use App\Models\User;
use App\Notifications\TestPublished;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * End-to-end test flow through the public API: teacher builds and publishes,
 * student starts, autosaves, resumes and submits; the server grades.
 */
class TestEngineTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private User $teacher;

    private User $student;

    private Subject $subject;

    private Group $group;

    protected function setUp(): void
    {
        parent::setUp();

        $this->institution = Institution::factory()->create();
        $this->teacher = User::factory()->teacher($this->institution)->create();
        $this->student = User::factory()->student($this->institution)->create();
        $this->subject = Subject::factory()->create(['institution_id' => $this->institution->id]);
        $this->group = Group::factory()->create(['institution_id' => $this->institution->id]);

        TeacherAssignment::query()->create([
            'institution_id' => $this->institution->id,
            'teacher_id' => $this->teacher->id,
            'subject_id' => $this->subject->id,
            'group_id' => $this->group->id,
        ]);
        StudentEnrollment::query()->create([
            'institution_id' => $this->institution->id,
            'student_id' => $this->student->id,
            'group_id' => $this->group->id,
            'academic_year_id' => $this->group->academic_year_id,
        ]);
    }

    public function test_full_flow_from_authoring_to_graded_result(): void
    {
        Notification::fake();

        $questionIds = collect(range(1, 2))->map(fn (int $n) => $this->actingAs($this->teacher)->postJson('/api/v1/teacher/questions', [
            'subject_id' => $this->subject->id,
            'prompt' => "Question $n",
            'type' => 'single_choice',
            'difficulty' => 'easy',
            'points' => 1,
            'options' => [['text' => 'Right', 'is_correct' => true], ['text' => 'Wrong', 'is_correct' => false]],
        ])->assertCreated()->json('data.id'))->all();

        $testId = $this->postJson('/api/v1/teacher/tests', [
            'subject_id' => $this->subject->id,
            'title' => 'Weekly quiz',
            'type' => 'weekly',
            'question_count' => 2,
            'duration_minutes' => 20,
            'attempt_limit' => 1,
            'pass_percentage' => 50,
            'randomize_questions' => false,
            'randomize_options' => false,
            'show_results' => true,
            'question_ids' => $questionIds,
        ])->assertCreated()->assertJsonPath('data.status', 'draft')->json('data.id');

        $this->postJson("/api/v1/teacher/tests/$testId/publish")->assertJsonValidationErrors('test');
        $this->postJson("/api/v1/teacher/tests/$testId/assignments", ['group_ids' => [$this->group->id]])->assertOk();
        $this->postJson("/api/v1/teacher/tests/$testId/publish")->assertOk()->assertJsonPath('data.status', 'published');

        Notification::assertSentTo($this->student, TestPublished::class);

        $this->actingAs($this->student)->getJson('/api/v1/student/tests')
            ->assertOk()
            ->assertJsonPath('data.0.id', $testId);

        $start = $this->postJson("/api/v1/student/tests/$testId/attempts")->assertCreated();
        $attemptId = $start->json('data.id');
        $this->assertStringNotContainsString('correct_option_ids', $start->getContent());
        $this->assertStringNotContainsString('is_correct', $start->getContent());
        $this->assertGreaterThan(1100, $start->json('data.remaining_seconds'));

        $questions = collect($start->json('data.questions'));
        $first = $questions[0];
        $correctOptionId = Question::query()->find($first['question_id'])->options->firstWhere('is_correct', true)->id;

        $this->putJson("/api/v1/student/attempts/$attemptId/answers", [
            'question_id' => $first['question_id'],
            'selected_option_ids' => [$correctOptionId],
        ], ['Idempotency-Key' => 'k-1'])->assertOk();

        // A retried request with the same key is a no-op, even with a different body.
        $this->putJson("/api/v1/student/attempts/$attemptId/answers", [
            'question_id' => $first['question_id'],
            'selected_option_ids' => [],
        ], ['Idempotency-Key' => 'k-1'])->assertOk()->assertJsonPath('data.selected_option_ids', [$correctOptionId]);

        // Starting again resumes the same attempt with saved answers.
        $this->postJson("/api/v1/student/tests/$testId/attempts")->assertOk()->assertJsonPath('data.id', $attemptId);
        $this->getJson("/api/v1/student/attempts/$attemptId")
            ->assertOk()
            ->assertJsonPath('data.answers.'.$first['question_id'], [$correctOptionId]);

        $submit = $this->postJson("/api/v1/student/attempts/$attemptId/submit")
            ->assertOk()
            ->assertJsonPath('data.correct_answers', 1)
            ->assertJsonPath('data.unanswered_answers', 1)
            ->assertJsonPath('data.percentage', 50)
            ->assertJsonPath('data.passed', true);

        $this->postJson("/api/v1/student/attempts/$attemptId/submit")
            ->assertOk()
            ->assertJsonPath('data.id', $submit->json('data.id'));

        $this->putJson("/api/v1/student/attempts/$attemptId/answers", [
            'question_id' => $first['question_id'],
            'selected_option_ids' => [$correctOptionId],
        ])->assertJsonValidationErrors('attempt');

        $this->postJson("/api/v1/student/tests/$testId/attempts")->assertJsonValidationErrors('test');

        $this->getJson('/api/v1/student/results/'.$submit->json('data.id'))
            ->assertOk()
            ->assertJsonCount(2, 'breakdown')
            ->assertJsonMissingPath('breakdown.0.correct_option_ids');

        $this->actingAs($this->teacher)->getJson("/api/v1/teacher/tests/$testId/analytics")
            ->assertOk()
            ->assertJsonCount(2, 'data');
        $this->putJson("/api/v1/teacher/tests/$testId", [])->assertStatus(422);
    }

    public function test_other_student_cannot_answer_or_submit_someone_elses_attempt(): void
    {
        $test = $this->publishedTestWithQuestion();
        $attemptId = $this->actingAs($this->student)->postJson("/api/v1/student/tests/{$test->id}/attempts")->json('data.id');
        $intruder = User::factory()->student($this->institution)->create();

        $this->actingAs($intruder)->getJson("/api/v1/student/attempts/$attemptId")->assertForbidden();
        $this->postJson("/api/v1/student/attempts/$attemptId/submit")->assertForbidden();
    }

    public function test_unassigned_student_cannot_start_test(): void
    {
        $test = $this->publishedTestWithQuestion();
        $outsider = User::factory()->student($this->institution)->create();

        $this->actingAs($outsider)->postJson("/api/v1/student/tests/{$test->id}/attempts")->assertForbidden();
    }

    public function test_options_from_other_questions_are_rejected(): void
    {
        $test = $this->publishedTestWithQuestion();
        $foreignOption = Question::factory()->withOptions()->create(['subject_id' => $this->subject->id])->options->first();
        $start = $this->actingAs($this->student)->postJson("/api/v1/student/tests/{$test->id}/attempts");

        $this->putJson('/api/v1/student/attempts/'.$start->json('data.id').'/answers', [
            'question_id' => $start->json('data.questions.0.question_id'),
            'selected_option_ids' => [$foreignOption->id],
        ])->assertJsonValidationErrors('selected_option_ids');
    }

    public function test_expired_attempts_are_finalized_by_the_scheduler_command(): void
    {
        $test = $this->publishedTestWithQuestion();
        $attemptId = $this->actingAs($this->student)->postJson("/api/v1/student/tests/{$test->id}/attempts")->json('data.id');

        $this->travel(31)->minutes();
        $this->artisan('attempts:finalize-expired')->assertSuccessful();

        $attempt = TestAttempt::withoutGlobalScopes()->find($attemptId);
        $this->assertSame('expired', $attempt->status->value);
        $this->assertNotNull($attempt->result()->withoutGlobalScopes()->first());
    }

    public function test_closed_window_prevents_start(): void
    {
        $test = $this->publishedTestWithQuestion(['ends_at' => now()->subMinute(), 'starts_at' => now()->subDay()]);

        $this->actingAs($this->student)->postJson("/api/v1/student/tests/{$test->id}/attempts")->assertJsonValidationErrors('test');
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function publishedTestWithQuestion(array $overrides = []): EduTest
    {
        $question = Question::factory()->withOptions()->create(['subject_id' => $this->subject->id, 'created_by' => $this->teacher->id]);
        $test = EduTest::factory()->published()->create([
            'subject_id' => $this->subject->id,
            'created_by' => $this->teacher->id,
            'question_count' => 1,
            ...$overrides,
        ]);
        $test->questions()->attach($question->id, ['position' => 1, 'institution_id' => $this->institution->id]);
        $test->assignments()->create(['institution_id' => $this->institution->id, 'group_id' => $this->group->id]);

        return $test;
    }
}
