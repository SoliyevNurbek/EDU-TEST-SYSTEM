<?php

namespace App\Services;

use App\Enums\PlanFeature;
use App\Enums\UserRole;
use App\Models\EduTest;
use App\Models\Group;
use App\Models\Institution;
use App\Models\Question;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Enforces the institution's active subscription: resource limits, storage and
 * plan features. Limit checks lock the institution row so concurrent creations
 * cannot both pass the same "one slot left" check; call them inside the
 * transaction that creates the resource.
 */
class PlanLimits
{
    public const STUDENTS = 'students';

    public const TEACHERS = 'teachers';

    public const GROUPS = 'groups';

    public const TESTS = 'tests';

    /**
     * @var array<string, string>
     */
    private const LIMIT_COLUMNS = [
        self::STUDENTS => 'max_students',
        self::TEACHERS => 'max_teachers',
        self::GROUPS => 'max_groups',
        self::TESTS => 'max_tests',
    ];

    /**
     * @var array<string, string>
     */
    private const LABELS = [
        self::STUDENTS => 'students',
        self::TEACHERS => 'teachers',
        self::GROUPS => 'groups',
        self::TESTS => 'tests',
    ];

    public function activeSubscription(int $institutionId): ?Subscription
    {
        return Subscription::query()
            ->with('plan')
            ->where('institution_id', $institutionId)
            ->where('status', 'active')
            ->whereDate('starts_at', '<=', now()->toDateString())
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhereDate('ends_at', '>=', now()->toDateString()))
            ->latest('starts_at')
            ->first();
    }

    /**
     * Throws a 422 when adding $adding resources of $resource would exceed the plan.
     * Locks the institution row for the rest of the surrounding transaction.
     */
    public function ensureCanAdd(int $institutionId, string $resource, int $adding = 1): void
    {
        Institution::query()->whereKey($institutionId)->lockForUpdate()->first();

        $plan = $this->requirePlan($institutionId);
        $limit = $plan->{self::LIMIT_COLUMNS[$resource]};

        if ($limit === null) {
            return;
        }

        $used = $this->usage($institutionId)[$resource];

        if ($used + $adding > $limit) {
            throw ValidationException::withMessages([
                'plan' => sprintf(
                    'Your "%s" plan allows %d %s (currently %d). Upgrade the plan to add more.',
                    $plan->name,
                    $limit,
                    self::LABELS[$resource],
                    $used,
                ),
            ]);
        }
    }

    public function ensureStorage(int $institutionId, int $addingBytes): void
    {
        Institution::query()->whereKey($institutionId)->lockForUpdate()->first();

        $plan = $this->requirePlan($institutionId);

        if ($plan->storage_limit_mb === null) {
            return;
        }

        $limitBytes = $plan->storage_limit_mb * 1024 * 1024;
        $used = $this->usage($institutionId)['storage_bytes'];

        if ($used + $addingBytes > $limitBytes) {
            throw ValidationException::withMessages([
                'plan' => sprintf('Storage limit of %d MB reached for the "%s" plan.', $plan->storage_limit_mb, $plan->name),
            ]);
        }
    }

    public function ensureFeature(int $institutionId, PlanFeature $feature): void
    {
        $plan = $this->requirePlan($institutionId);

        if (! in_array($feature->value, $plan->features ?? [], true)) {
            throw ValidationException::withMessages([
                'plan' => sprintf('"%s" is not included in the "%s" plan.', $feature->label(), $plan->name),
            ]);
        }
    }

    public function hasFeature(int $institutionId, PlanFeature $feature): bool
    {
        $plan = $this->activeSubscription($institutionId)?->plan;

        return $plan !== null && in_array($feature->value, $plan->features ?? [], true);
    }

    /**
     * @return array{students: int, teachers: int, groups: int, tests: int, storage_bytes: int}
     */
    public function usage(int $institutionId): array
    {
        $members = $this->memberCounts($institutionId);

        return [
            self::STUDENTS => $members[UserRole::Student->value] ?? 0,
            self::TEACHERS => $members[UserRole::Teacher->value] ?? 0,
            self::GROUPS => Group::query()->withoutGlobalScopes()->where('institution_id', $institutionId)->whereNull('deleted_at')->count(),
            self::TESTS => EduTest::query()->withoutGlobalScopes()->where('institution_id', $institutionId)->whereNull('deleted_at')->count(),
            'storage_bytes' => (int) Question::query()->withoutGlobalScopes()->where('institution_id', $institutionId)->whereNull('deleted_at')->sum('image_size'),
        ];
    }

    /**
     * Student and teacher counts in one grouped query (no per-role lookups).
     *
     * @return array<string, int>
     */
    private function memberCounts(int $institutionId): array
    {
        return DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->join('users', 'users.id', '=', 'model_has_roles.model_id')
            ->where('model_has_roles.model_type', (new User)->getMorphClass())
            ->where('roles.guard_name', 'web')
            ->whereIn('roles.name', [UserRole::Student->value, UserRole::Teacher->value])
            ->where('users.institution_id', $institutionId)
            ->groupBy('roles.name')
            ->selectRaw('roles.name as role, COUNT(*) as total')
            ->pluck('total', 'role')
            ->map(fn ($total) => (int) $total)
            ->all();
    }

    /**
     * Usage next to the plan limits, for dashboards.
     *
     * @return array<string, mixed>
     */
    public function summary(int $institutionId): array
    {
        $subscription = $this->activeSubscription($institutionId);
        $plan = $subscription?->plan;
        $usage = $this->usage($institutionId);

        return [
            'plan' => $plan?->only(['id', 'name', 'code']),
            'ends_at' => $subscription?->ends_at?->toDateString(),
            'features' => $plan?->features ?? [],
            'limits' => [
                self::STUDENTS => ['used' => $usage[self::STUDENTS], 'limit' => $plan?->max_students],
                self::TEACHERS => ['used' => $usage[self::TEACHERS], 'limit' => $plan?->max_teachers],
                self::GROUPS => ['used' => $usage[self::GROUPS], 'limit' => $plan?->max_groups],
                self::TESTS => ['used' => $usage[self::TESTS], 'limit' => $plan?->max_tests],
                'storage_mb' => ['used' => round($usage['storage_bytes'] / 1048576, 2), 'limit' => $plan?->storage_limit_mb],
            ],
        ];
    }

    /**
     * Expire subscriptions whose end date has passed (scheduled daily).
     */
    public function expireEndedSubscriptions(): int
    {
        return DB::table('subscriptions')
            ->where('status', 'active')
            ->whereNotNull('ends_at')
            ->whereDate('ends_at', '<', now()->toDateString())
            ->update(['status' => 'expired', 'updated_at' => now()]);
    }

    /**
     * The plan of the current subscription. A plan's is_active flag only controls
     * whether it can be sold; existing subscribers keep their plan.
     */
    private function requirePlan(int $institutionId): SubscriptionPlan
    {
        $plan = $this->activeSubscription($institutionId)?->plan;

        if ($plan === null) {
            throw ValidationException::withMessages([
                'plan' => 'Your institution has no active subscription. Contact the platform administrator.',
            ]);
        }

        return $plan;
    }
}
