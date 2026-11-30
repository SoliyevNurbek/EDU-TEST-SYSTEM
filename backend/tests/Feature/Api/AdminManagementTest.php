<?php

namespace Tests\Feature\Api;

use App\Models\AcademicYear;
use App\Models\Direction;
use App\Models\Group;
use App\Models\Institution;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminManagementTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->institution = Institution::factory()->create();
        $this->admin = User::factory()->admin($this->institution)->create();
    }

    public function test_admin_builds_academic_structure(): void
    {
        $this->actingAs($this->admin);

        $subjectId = $this->postJson('/api/v1/admin/subjects', ['name' => 'Algebra', 'code' => 'ALG'])->assertCreated()->json('data.id');
        $directionId = $this->postJson('/api/v1/admin/directions', ['name' => 'Exact sciences', 'code' => 'EXACT', 'subject_ids' => [$subjectId]])
            ->assertCreated()
            ->assertJsonPath('data.subjects.0.id', $subjectId)
            ->json('data.id');
        $yearId = $this->postJson('/api/v1/admin/academic-years', ['name' => '2026-2027', 'starts_at' => '2026-09-01', 'ends_at' => '2027-06-30', 'is_current' => true])
            ->assertCreated()->json('data.id');
        $this->postJson('/api/v1/admin/academic-years', ['name' => '2025-2026', 'starts_at' => '2027-09-01', 'ends_at' => '2026-06-30'])
            ->assertJsonValidationErrors('ends_at');

        $groupId = $this->postJson('/api/v1/admin/groups', ['name' => 'A-101', 'direction_id' => $directionId, 'academic_year_id' => $yearId])
            ->assertCreated()
            ->assertJsonPath('data.direction.id', $directionId)
            ->json('data.id');
        $this->postJson('/api/v1/admin/groups', ['name' => 'A-101', 'direction_id' => $directionId, 'academic_year_id' => $yearId])
            ->assertJsonValidationErrors('name');

        $this->getJson('/api/v1/admin/groups?all=1')->assertOk()->assertJsonCount(1, 'data');
        $this->putJson("/api/v1/admin/subjects/$subjectId", ['name' => 'Algebra I', 'code' => 'ALG'])->assertOk()->assertJsonPath('data.name', 'Algebra I');
        $this->deleteJson("/api/v1/admin/groups/$groupId")->assertNoContent();
    }

    public function test_admin_creates_student_in_group_and_teacher_with_assignment(): void
    {
        $group = Group::factory()->create(['institution_id' => $this->institution->id]);
        $subject = Subject::factory()->create(['institution_id' => $this->institution->id]);
        $this->actingAs($this->admin);

        $studentId = $this->postJson('/api/v1/admin/students', [
            'name' => 'Ali Valiyev', 'email' => 'ali@example.com', 'student_number' => 'ST-1001',
            'password' => 'Secret123!', 'group_id' => $group->id,
        ])->assertCreated()->assertJsonPath('data.groups.0.id', $group->id)->json('data.id');

        $this->getJson("/api/v1/admin/students?filter[group_id]={$group->id}")->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/admin/students?search=ST-1001')->assertJsonPath('data.0.id', $studentId);

        $this->postJson('/api/v1/admin/students', ['name' => 'No number', 'email' => 'x@example.com', 'password' => 'Secret123!'])
            ->assertJsonValidationErrors('student_number');

        $teacherId = $this->postJson('/api/v1/admin/teachers', ['name' => 'Teacher', 'email' => 't@example.com', 'password' => 'Secret123!'])
            ->assertCreated()->json('data.id');
        $this->postJson("/api/v1/admin/teachers/$teacherId/assignments", ['subject_id' => $subject->id, 'group_id' => $group->id])
            ->assertCreated()
            ->assertJsonPath('data.assignments.0.subject.id', $subject->id);

        $this->deleteJson("/api/v1/admin/students/$studentId")->assertNoContent();
    }

    public function test_reports_rankings_settings_and_audit_endpoints_respond(): void
    {
        $this->actingAs($this->admin);

        $this->getJson('/api/v1/admin/reports')->assertOk()->assertJsonStructure(['data' => ['by_subject', 'by_group', 'distribution', 'totals']]);
        $this->getJson('/api/v1/admin/rankings?period=month')->assertOk()->assertJsonPath('data', []);
        $this->getJson('/api/v1/admin/monitoring')->assertOk();
        $this->get('/api/v1/admin/results/export')->assertOk()->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $this->putJson('/api/v1/admin/settings', [
            'institution' => ['name' => 'Renamed', 'timezone' => 'Asia/Tashkent', 'locale' => 'uz'],
            'settings' => ['default_test_duration' => 45, 'default_pass_percentage' => 55, 'allow_result_review' => false, 'ranking_visible_to_students' => false],
        ])->assertOk()->assertJsonPath('data.institution.name', 'Renamed')->assertJsonPath('data.settings.default_test_duration', 45);

        $this->getJson('/api/v1/admin/audit-logs')->assertOk()->assertJsonPath('data.0.action', 'institution.settings_updated');

        $student = User::factory()->student($this->institution)->create();
        $this->actingAs($student)->getJson('/api/v1/student/rankings')->assertForbidden();
    }

    public function test_unused_direction_and_year_factories_are_tenant_bound(): void
    {
        $direction = Direction::factory()->create(['institution_id' => $this->institution->id]);
        $year = AcademicYear::factory()->create(['institution_id' => $this->institution->id]);

        $this->actingAs($this->admin)->getJson('/api/v1/admin/directions')->assertJsonPath('data.0.id', $direction->id);
        $this->getJson('/api/v1/admin/academic-years')->assertJsonPath('data.0.id', $year->id);
    }
}
