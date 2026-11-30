<?php

namespace Tests\Feature\Api;

use App\Models\EduTest;
use App\Models\Group;
use App\Models\Institution;
use App\Models\Question;
use App\Models\Result;
use App\Models\Subject;
use App\Models\TeacherAssignment;
use App\Models\TestAttempt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    private Institution $own;

    private Institution $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->own = Institution::factory()->create();
        $this->other = Institution::factory()->create();
    }

    public function test_admin_lists_only_own_students_and_cannot_touch_foreign_student(): void
    {
        $admin = User::factory()->admin($this->own)->create();
        $ownStudent = User::factory()->student($this->own)->create();
        $foreignStudent = User::factory()->student($this->other)->create();

        $this->actingAs($admin)->getJson('/api/v1/admin/students')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $ownStudent->id);

        $this->getJson("/api/v1/admin/students/{$foreignStudent->id}")->assertNotFound();
        $this->putJson("/api/v1/admin/students/{$foreignStudent->id}", [
            'name' => 'Hijacked', 'email' => 'x@example.com', 'student_number' => 'X1',
        ])->assertNotFound();
        $this->deleteJson("/api/v1/admin/students/{$foreignStudent->id}")->assertNotFound();

        $this->assertSame($foreignStudent->name, $foreignStudent->fresh()->name);
    }

    public function test_admin_catalog_is_scoped_and_foreign_ids_are_rejected(): void
    {
        $admin = User::factory()->admin($this->own)->create();
        Subject::factory()->create(['institution_id' => $this->own->id, 'name' => 'Own subject']);
        $foreignSubject = Subject::factory()->create(['institution_id' => $this->other->id]);
        $foreignGroup = Group::factory()->create(['institution_id' => $this->other->id]);

        $this->actingAs($admin)->getJson('/api/v1/admin/subjects')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Own subject');

        $this->getJson("/api/v1/admin/subjects/{$foreignSubject->id}")->assertNotFound();
        $this->deleteJson("/api/v1/admin/groups/{$foreignGroup->id}")->assertNotFound();

        $this->postJson('/api/v1/admin/students', [
            'name' => 'New student',
            'email' => 'new@example.com',
            'student_number' => 'ST-NEW',
            'password' => 'Secret123!',
            'group_id' => $foreignGroup->id,
        ])->assertJsonValidationErrors('group_id');
    }

    public function test_same_subject_code_is_allowed_in_different_institutions(): void
    {
        Subject::factory()->create(['institution_id' => $this->other->id, 'code' => 'MATH']);
        $admin = User::factory()->admin($this->own)->create();

        $this->actingAs($admin)->postJson('/api/v1/admin/subjects', ['name' => 'Mathematics', 'code' => 'MATH'])
            ->assertCreated()
            ->assertJsonPath('data.institution_id', $this->own->id);

        $this->postJson('/api/v1/admin/subjects', ['name' => 'Again', 'code' => 'MATH'])->assertJsonValidationErrors('code');
    }

    public function test_teacher_cannot_read_foreign_questions_or_tests(): void
    {
        $teacher = User::factory()->teacher($this->own)->create();
        $foreignSubject = Subject::factory()->create(['institution_id' => $this->other->id]);
        $foreignQuestion = Question::factory()->withOptions()->create(['subject_id' => $foreignSubject->id]);
        $foreignTest = EduTest::factory()->create(['subject_id' => $foreignSubject->id]);

        $this->actingAs($teacher)->getJson("/api/v1/teacher/questions/{$foreignQuestion->id}")->assertNotFound();
        $this->getJson("/api/v1/teacher/tests/{$foreignTest->id}")->assertNotFound();
        $this->getJson('/api/v1/teacher/questions')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_teacher_cannot_author_questions_for_unassigned_subject(): void
    {
        $teacher = User::factory()->teacher($this->own)->create();
        $subject = Subject::factory()->create(['institution_id' => $this->own->id]);

        $payload = [
            'subject_id' => $subject->id,
            'prompt' => '2 + 2 = ?',
            'type' => 'single_choice',
            'difficulty' => 'easy',
            'points' => 1,
            'options' => [['text' => '4', 'is_correct' => true], ['text' => '5', 'is_correct' => false]],
        ];

        $this->actingAs($teacher)->postJson('/api/v1/teacher/questions', $payload)->assertJsonValidationErrors('subject_id');

        TeacherAssignment::query()->create(['institution_id' => $this->own->id, 'teacher_id' => $teacher->id, 'subject_id' => $subject->id]);

        $this->postJson('/api/v1/teacher/questions', $payload)->assertCreated();
    }

    public function test_student_cannot_start_foreign_test_or_read_foreign_result(): void
    {
        $student = User::factory()->student($this->own)->create();
        $foreignTest = EduTest::factory()->published()->create([
            'subject_id' => Subject::factory()->create(['institution_id' => $this->other->id])->id,
        ]);

        $this->actingAs($student)->postJson("/api/v1/student/tests/{$foreignTest->id}/attempts")->assertNotFound();

        $foreignStudent = User::factory()->student($this->other)->create();
        $result = Result::withoutGlobalScopes()->create([
            'institution_id' => $this->other->id,
            'attempt_id' => TestAttempt::withoutGlobalScopes()->create([
                'institution_id' => $this->other->id,
                'test_id' => $foreignTest->id,
                'student_id' => $foreignStudent->id,
                'question_snapshot' => [],
                'started_at' => now(),
                'expires_at' => now()->addHour(),
                'status' => 'submitted',
            ])->id,
            'test_id' => $foreignTest->id,
            'student_id' => $foreignStudent->id,
            'score' => 1, 'percentage' => 100, 'correct_answers' => 1, 'incorrect_answers' => 0,
            'unanswered_answers' => 0, 'elapsed_seconds' => 10,
        ]);

        $this->getJson("/api/v1/student/results/{$result->id}")->assertNotFound();
        $this->getJson('/api/v1/student/results')->assertOk()->assertJsonCount(0, 'data');
    }
}
