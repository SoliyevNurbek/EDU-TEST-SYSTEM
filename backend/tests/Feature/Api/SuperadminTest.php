<?php

namespace Tests\Feature\Api;

use App\Models\Institution;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SuperadminTest extends TestCase
{
    use RefreshDatabase;

    private User $superadmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superadmin = User::factory()->superadmin()->create();
    }

    public function test_creating_an_institution_creates_its_first_admin_who_can_log_in(): void
    {
        $this->actingAs($this->superadmin)->postJson('/api/v1/superadmin/institutions', [
            'name' => 'Tashkent Lyceum',
            'code' => 'TASH-LYC',
            'admin' => ['name' => 'Lyceum Admin', 'email' => 'admin@lyceum.uz', 'password' => 'Secret123!'],
        ])->assertCreated()->assertJsonPath('data.code', 'TASH-LYC')->assertJsonPath('data.users_count', 1);

        $admin = User::query()->where('email', 'admin@lyceum.uz')->firstOrFail();
        $this->assertTrue($admin->hasRole('admin'));
        $this->assertSame('TASH-LYC', $admin->institution->code);

        $this->postJson('/api/v1/superadmin/institutions', [
            'name' => 'Duplicate', 'code' => 'TASH-LYC',
            'admin' => ['name' => 'X', 'email' => 'admin@lyceum.uz', 'password' => 'Secret123!'],
        ])->assertJsonValidationErrors(['code', 'admin.email']);
    }

    public function test_institution_list_supports_search_filter_and_pagination(): void
    {
        Institution::factory()->count(3)->create();
        Institution::factory()->suspended()->create(['name' => 'Closed Academy']);

        $this->actingAs($this->superadmin)->getJson('/api/v1/superadmin/institutions?per_page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 4)
            ->assertJsonStructure(['data', 'links', 'meta' => ['current_page', 'last_page', 'per_page', 'total']]);

        $this->getJson('/api/v1/superadmin/institutions?filter[status]=suspended')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Closed Academy');

        $this->getJson('/api/v1/superadmin/institutions?search=Closed')->assertJsonCount(1, 'data');
    }

    public function test_domains_plans_and_subscriptions_lifecycle(): void
    {
        $institution = Institution::factory()->create();
        $this->actingAs($this->superadmin);

        $this->postJson("/api/v1/superadmin/institutions/{$institution->id}/domains", ['domain' => 'school.edutest.uz', 'is_primary' => true])->assertCreated();
        $this->postJson("/api/v1/superadmin/institutions/{$institution->id}/domains", ['domain' => 'not a domain'])->assertJsonValidationErrors('domain');

        $planId = $this->postJson('/api/v1/superadmin/subscription-plans', [
            'name' => 'Standard', 'code' => 'standard', 'price' => 990000, 'billing_period' => 'monthly', 'max_students' => 300,
        ])->assertCreated()->json('data.id');

        $first = $this->postJson('/api/v1/superadmin/subscriptions', [
            'institution_id' => $institution->id, 'subscription_plan_id' => $planId, 'starts_at' => now()->toDateString(),
        ])->assertCreated()->json('data.id');

        $this->postJson('/api/v1/superadmin/subscriptions', [
            'institution_id' => $institution->id, 'subscription_plan_id' => $planId, 'starts_at' => now()->toDateString(),
        ])->assertCreated();

        $this->getJson("/api/v1/superadmin/subscriptions?filter[institution_id]={$institution->id}&filter[status]=active")->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/superadmin/subscriptions?filter[status]=cancelled')->assertJsonPath('data.0.id', $first);

        $this->deleteJson("/api/v1/superadmin/subscription-plans/$planId")->assertStatus(409);
        $this->deleteJson('/api/v1/superadmin/subscription-plans/'.SubscriptionPlan::factory()->create()->id)->assertNoContent();
    }

    public function test_global_users_can_be_filtered_and_disabled(): void
    {
        $teacher = User::factory()->teacher()->create();
        User::factory()->student()->create();

        $this->actingAs($this->superadmin)->getJson('/api/v1/superadmin/users?filter[role]=teacher')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $teacher->id);

        $this->patchJson("/api/v1/superadmin/users/{$teacher->id}", ['status' => 'disabled'])->assertOk();
        $this->assertSame('disabled', $teacher->fresh()->status);
    }

    public function test_health_settings_analytics_and_audit_logs(): void
    {
        $this->actingAs($this->superadmin);

        $this->getJson('/api/v1/superadmin/health')->assertOk()->assertJsonPath('data.status', 'ok')->assertJsonPath('data.checks.database.ok', true);
        $this->getJson('/api/v1/superadmin/analytics?days=7')->assertOk()->assertJsonPath('data.days', 7);

        $this->putJson('/api/v1/superadmin/settings/security', [
            'password_min_length' => 10, 'session_lifetime_minutes' => 60, 'max_login_attempts' => 5, 'require_strong_passwords' => true,
        ])->assertOk()->assertJsonPath('data.password_min_length', 10);
        $this->getJson('/api/v1/superadmin/settings/security')->assertJsonPath('data.session_lifetime_minutes', 60);

        $this->getJson('/api/v1/superadmin/audit-logs?filter[action]=platform.settings_updated')->assertOk()->assertJsonCount(1, 'data');
    }
}
