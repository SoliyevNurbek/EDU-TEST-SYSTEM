<?php

namespace Tests\Feature\Api;

use App\Models\EduTest;
use App\Models\Group;
use App\Models\Institution;
use App\Models\Question;
use App\Models\Result;
use App\Models\StudentEnrollment;
use App\Models\StudentResponse;
use App\Models\Subject;
use App\Models\TestAttempt;
use App\Models\User;
use App\Services\TestAttemptService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Production edge cases of the test engine: concurrency, reconnects, timer,
 * idempotency, snapshot isolation and answer secrecy.
 */
class TestEngineEdgeCasesTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private User $student;

    private EduTest $test;

    private Question $question;

    protected function setUp(): void
    {
        parent::setUp();

        $this->institution = Institution::factory()->create();
        $subject = Subject::factory()->create(['institution_id' => $this->institution->id]);
        $group = Group::factory()->create(['institution_id' => $this->institution->id]);
        $this->student = User::factory()->student($this->institution)->create();
        StudentEnrollment::query()->create(['institution_id' => $this->institution->id, 'student_id' => $this->student->id, 'group_id' => $group->id, 'academic_year_id' => $group->academic_year_id]);

        $this->question = Question::factory()->withOptions()->create(['subject_id' => $subject->id, 'prompt' => 'Original prompt']);
        $this->test = EduTest::factory()->published()->create(['subject_id' => $subject->id, 'question_count' => 1, 'duration_minutes' => 10, 'attempt_limit' => 2]);
        $this->test->questions()->attach($this->question->id, ['position' => 1, 'institution_id' => $this->institution->id]);
        $this->test->assignments()->create(['institution_id' => $this->institution->id, 'group_id' => $group->id]);
    }

    private function start(string $device = 'Phone'): TestResponse
    {
        return $this->actingAs($this->student)->withHeader('User-Agent', $device)->postJson("/api/v1/student/tests/{$this->test->id}/attempts");
    }

    private function correctOption(): int
    {
        return $this->question->options->firstWhere('is_correct', true)->id;
    }

    private function wrongOption(): int
    {
        return $this->question->options->firstWhere('is_correct', false)->id;
    }

    /**
     * Correct option ids must never appear, and options must never carry an
     * is_correct flag. (A result breakdown may say whether the student's own
     * answer was correct, when the test allows review.)
     */
    private function assertNoAnswerLeak(TestResponse $response): void
    {
        $content = $response->getContent();
        $this->assertStringNotContainsString('correct_option_ids', $content);
        $this->assertDoesNotMatchRegularExpression('/"options":\[[^\]]*is_correct/', $content);
        $this->assertStringNotContainsString('"is_correct":true}', str_replace('"answered":true,"is_correct":true', '', $content));
    }

    public function test_starting_from_two_devices_returns_one_attempt(): void
    {
        $first = $this->start('Phone')->assertCreated();
        $second = $this->start('Laptop')->assertOk();

        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertSame(1, TestAttempt::query()->count());
    }

    public function test_reconnect_reload_and_server_restart_resume_saved_state(): void
    {
        $attemptId = $this->start()->json('data.id');
        $this->putJson("/api/v1/student/attempts/$attemptId/answers", ['question_id' => $this->question->id, 'selected_option_ids' => [$this->correctOption()]], ['Idempotency-Key' => 'a1'])->assertOk();

        // Reload, closed browser or restarted server: nothing survives but the database.
        $this->app['auth']->forgetGuards();
        $this->app['cache']->flush();
        $this->travel(2)->minutes();

        $resumed = $this->actingAs($this->student)->getJson("/api/v1/student/attempts/$attemptId")->assertOk()
            ->assertJsonPath('data.answers.'.$this->question->id, [$this->correctOption()]);
        $this->assertLessThanOrEqual(8 * 60, $resumed->json('data.remaining_seconds'));
        $this->assertGreaterThan(7 * 60, $resumed->json('data.remaining_seconds'));
        $this->assertNoAnswerLeak($resumed);
    }

    public function test_duplicate_and_retried_answer_requests_are_idempotent(): void
    {
        $attemptId = $this->start()->json('data.id');
        $url = "/api/v1/student/attempts/$attemptId/answers";

        foreach (range(1, 3) as $retry) {
            $this->putJson($url, ['question_id' => $this->question->id, 'selected_option_ids' => [$this->wrongOption()]], ['Idempotency-Key' => 'same-key'])->assertOk();
        }
        $this->putJson($url, ['question_id' => $this->question->id, 'selected_option_ids' => [$this->correctOption()]], ['Idempotency-Key' => 'same-key'])
            ->assertJsonPath('data.selected_option_ids', [$this->wrongOption()]);

        // A new change (new key) replaces the answer; the latest decision wins.
        $this->putJson($url, ['question_id' => $this->question->id, 'selected_option_ids' => [$this->correctOption()]], ['Idempotency-Key' => 'next-key'])->assertOk();

        $this->assertSame(1, StudentResponse::query()->count());
        $this->postJson("/api/v1/student/attempts/$attemptId/submit")->assertJsonPath('data.correct_answers', 1);
    }

    public function test_duplicate_and_simultaneous_submissions_create_one_result(): void
    {
        $attemptId = $this->start()->json('data.id');

        $results = collect(range(1, 4))->map(fn () => $this->postJson("/api/v1/student/attempts/$attemptId/submit")->assertOk()->json('data.id'));
        $attempt = TestAttempt::query()->find($attemptId);
        app(TestAttemptService::class)->submit($attempt);
        app(TestAttemptService::class)->submit($attempt->fresh());

        $this->assertCount(1, $results->unique());
        $this->assertSame(1, Result::query()->where('attempt_id', $attemptId)->count());
    }

    public function test_answers_after_the_timer_are_rejected_and_the_attempt_is_auto_submitted(): void
    {
        $attemptId = $this->start()->json('data.id');
        $this->putJson("/api/v1/student/attempts/$attemptId/answers", ['question_id' => $this->question->id, 'selected_option_ids' => [$this->correctOption()]])->assertOk();

        $this->travel(11)->minutes();

        $this->putJson("/api/v1/student/attempts/$attemptId/answers", ['question_id' => $this->question->id, 'selected_option_ids' => [$this->wrongOption()]])
            ->assertJsonValidationErrors('attempt');

        $attempt = TestAttempt::query()->find($attemptId);
        $this->assertSame('expired', $attempt->status->value);
        $this->assertSame(1, $attempt->result->correct_answers, 'The answer saved in time is graded; the late one is not.');
        $this->assertSame(600, $attempt->result->elapsed_seconds, 'Elapsed time is capped at the duration.');
    }

    public function test_client_cannot_extend_the_server_timer(): void
    {
        $start = $this->start();
        $attemptId = $start->json('data.id');
        $expiresAt = $start->json('data.expires_at');

        $this->putJson("/api/v1/student/attempts/$attemptId/answers", [
            'question_id' => $this->question->id, 'selected_option_ids' => [$this->correctOption()],
            'expires_at' => now()->addYear()->toIso8601String(), 'remaining_seconds' => 999999,
        ])->assertOk();

        $this->assertSame($expiresAt, TestAttempt::query()->find($attemptId)->expires_at->toIso8601String());
    }

    public function test_editing_questions_after_an_attempt_does_not_change_its_grading(): void
    {
        $attemptId = $this->start()->json('data.id');
        $this->putJson("/api/v1/student/attempts/$attemptId/answers", ['question_id' => $this->question->id, 'selected_option_ids' => [$this->correctOption()]])->assertOk();

        // Teacher rewrites the question and flips the correct answer while the attempt is open.
        $this->question->update(['prompt' => 'Rewritten prompt']);
        $this->question->options()->update(['is_correct' => false]);
        $this->question->options()->whereKey($this->wrongOption())->update(['is_correct' => true]);

        $this->getJson("/api/v1/student/attempts/$attemptId")->assertJsonPath('data.questions.0.prompt', 'Original prompt');
        $this->postJson("/api/v1/student/attempts/$attemptId/submit")->assertJsonPath('data.correct_answers', 1);
    }

    public function test_correct_answers_never_reach_student_endpoints(): void
    {
        $start = $this->start();
        $attemptId = $start->json('data.id');
        $this->assertNoAnswerLeak($start);
        $this->assertNoAnswerLeak($this->putJson("/api/v1/student/attempts/$attemptId/answers", ['question_id' => $this->question->id, 'selected_option_ids' => [$this->wrongOption()]]));
        $submit = $this->postJson("/api/v1/student/attempts/$attemptId/submit");
        $this->assertNoAnswerLeak($submit);

        foreach (['/api/v1/student/attempts', '/api/v1/student/results', '/api/v1/student/results/'.$submit->json('data.id'), "/api/v1/student/attempts/$attemptId", '/api/v1/student/tests', '/api/v1/student/dashboard'] as $url) {
            $this->assertNoAnswerLeak($this->getJson($url)->assertOk());
        }

        $this->getJson("/api/v1/teacher/questions/{$this->question->id}")->assertForbidden();
    }

    public function test_cross_tenant_and_cross_student_attempt_access_is_denied(): void
    {
        $attemptId = $this->start()->json('data.id');
        $this->app['auth']->forgetGuards();

        $classmate = User::factory()->student($this->institution)->create();
        $foreigner = User::factory()->student(Institution::factory()->create())->create();

        $this->actingAs($classmate)->getJson("/api/v1/student/attempts/$attemptId")->assertForbidden();
        $this->putJson("/api/v1/student/attempts/$attemptId/answers", ['question_id' => $this->question->id, 'selected_option_ids' => []])->assertForbidden();

        $this->actingAs($foreigner)->getJson("/api/v1/student/attempts/$attemptId")->assertNotFound();
        $this->postJson("/api/v1/student/attempts/$attemptId/submit")->assertNotFound();
        $this->postJson("/api/v1/student/tests/{$this->test->id}/attempts")->assertNotFound();
    }

    public function test_attempt_limit_counts_every_attempt(): void
    {
        $first = $this->start()->json('data.id');
        $this->postJson("/api/v1/student/attempts/$first/submit")->assertOk();
        $second = $this->start()->assertCreated()->json('data.id');
        $this->postJson("/api/v1/student/attempts/$second/submit")->assertOk();

        $this->start()->assertJsonValidationErrors('test');
        $this->assertSame(2, TestAttempt::query()->count());
    }
}
