<?php

namespace Tests\Feature\Api;

use App\Models\Group;
use App\Models\Institution;
use App\Models\Subject;
use App\Models\TeacherAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlanLimitsTest extends TestCase
{
    use RefreshDatabase;

    private function studentPayload(string $suffix): array
    {
        return ['name' => "Student $suffix", 'email' => "s$suffix@example.com", 'student_number' => "ST-LIM-$suffix", 'password' => 'Secret123!'];
    }

    public function test_student_limit_is_enforced_without_touching_existing_data(): void
    {
        $institution = Institution::factory()->onPlan(['name' => 'Basic', 'max_students' => 2])->create();
        $admin = User::factory()->admin($institution)->create();
        $this->actingAs($admin);

        $this->postJson('/api/v1/admin/students', $this->studentPayload('1'))->assertCreated();
        $this->postJson('/api/v1/admin/students', $this->studentPayload('2'))->assertCreated();

        $this->postJson('/api/v1/admin/students', $this->studentPayload('3'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('plan')
            ->assertJsonPath('errors.plan.0', 'Your "Basic" plan allows 2 students (currently 2). Upgrade the plan to add more.');

        $this->assertSame(2, User::query()->role('student')->where('institution_id', $institution->id)->count());

        $this->getJson('/api/v1/admin/dashboard')
            ->assertJsonPath('data.usage.limits.students.used', 2)
            ->assertJsonPath('data.usage.limits.students.limit', 2);
    }

    public function test_teacher_group_and_test_limits(): void
    {
        $institution = Institution::factory()->onPlan(['max_teachers' => 1, 'max_groups' => 1, 'max_tests' => 1])->create();
        $admin = User::factory()->admin($institution)->create();
        $this->actingAs($admin);

        $this->postJson('/api/v1/admin/teachers', ['name' => 'T1', 'email' => 't1@example.com', 'password' => 'Secret123!'])->assertCreated();
        $this->postJson('/api/v1/admin/teachers', ['name' => 'T2', 'email' => 't2@example.com', 'password' => 'Secret123!'])->assertJsonValidationErrors('plan');

        $existing = Group::factory()->create(['institution_id' => $institution->id]);
        $this->postJson('/api/v1/admin/groups', ['name' => 'G2', 'direction_id' => $existing->direction_id, 'academic_year_id' => $existing->academic_year_id])
            ->assertJsonValidationErrors('plan');

        $teacher = User::query()->where('email', 't1@example.com')->first();
        $subject = Subject::factory()->create(['institution_id' => $institution->id]);
        TeacherAssignment::query()->create(['institution_id' => $institution->id, 'teacher_id' => $teacher->id, 'subject_id' => $subject->id]);
        $test = ['subject_id' => $subject->id, 'title' => 'T', 'type' => 'weekly', 'question_count' => 1, 'duration_minutes' => 10, 'attempt_limit' => 1, 'pass_percentage' => 50, 'randomize_questions' => false, 'randomize_options' => false, 'show_results' => true];

        $this->actingAs($teacher)->postJson('/api/v1/teacher/tests', $test)->assertCreated();
        $this->postJson('/api/v1/teacher/tests', $test)->assertJsonValidationErrors('plan');
    }

    public function test_institution_without_or_with_expired_subscription_cannot_add_members(): void
    {
        $institution = Institution::factory()->withoutSubscription()->create();
        $admin = User::factory()->admin($institution)->create();

        $this->actingAs($admin)->postJson('/api/v1/admin/students', $this->studentPayload('9'))
            ->assertJsonPath('errors.plan.0', 'Your institution has no active subscription. Contact the platform administrator.');

        $expired = Institution::factory()->onPlan(['max_students' => 100])->create();
        $expired->subscriptions()->where('status', 'active')->update(['ends_at' => now()->subDay()->toDateString(), 'starts_at' => now()->subMonth()->toDateString()]);
        $expiredAdmin = User::factory()->admin($expired)->create();

        $this->actingAs($expiredAdmin)->postJson('/api/v1/admin/students', $this->studentPayload('10'))->assertJsonValidationErrors('plan');

        $this->artisan('subscriptions:expire')->assertSuccessful();
        $this->assertSame('expired', $expired->subscriptions()->latest('id')->first()->status);
    }

    public function test_superadmin_manages_limits_and_sees_usage(): void
    {
        $superadmin = User::factory()->superadmin()->create();
        $institution = Institution::factory()->create();
        User::factory()->student($institution)->count(3)->create();

        $this->actingAs($superadmin)->postJson('/api/v1/superadmin/subscription-plans', [
            'name' => 'Custom', 'code' => 'custom', 'price' => 1, 'billing_period' => 'monthly',
            'max_students' => 3, 'max_groups' => 5, 'storage_limit_mb' => 100, 'features' => ['excel_import', 'unknown_feature'],
        ])->assertJsonValidationErrors('features.1');

        $planId = $this->postJson('/api/v1/superadmin/subscription-plans', [
            'name' => 'Custom', 'code' => 'custom', 'price' => 1, 'billing_period' => 'monthly',
            'max_students' => 3, 'max_groups' => 5, 'storage_limit_mb' => 100, 'features' => ['excel_import'],
        ])->assertCreated()->assertJsonPath('data.max_groups', 5)->json('data.id');

        $this->postJson('/api/v1/superadmin/subscriptions', ['institution_id' => $institution->id, 'subscription_plan_id' => $planId, 'starts_at' => now()->toDateString()])->assertCreated();

        $this->getJson("/api/v1/superadmin/institutions/{$institution->id}")
            ->assertJsonPath('usage.plan.code', 'custom')
            ->assertJsonPath('usage.limits.students.used', 3)
            ->assertJsonPath('usage.limits.students.limit', 3)
            ->assertJsonPath('usage.features', ['excel_import']);
    }
}
