<?php

namespace App\Http\Controllers\Api\V1\Superadmin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Resources\AuditLogResource;
use App\Models\AuditLog;
use App\Models\EduTest;
use App\Models\Institution;
use App\Models\PlatformSetting;
use App\Models\Result;
use App\Models\Subscription;
use App\Models\TestAttempt;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\ListQuery;
use App\Support\SecurityPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Platform-level dashboard, analytics, health, audit trail and settings.
 */
class PlatformController extends Controller
{
    /**
     * @var array<string, array<string, mixed>>
     */
    private const SETTING_DEFAULTS = [
        'general' => ['platform_name' => 'EDU Test System', 'support_email' => null, 'default_locale' => 'uz', 'maintenance_message' => null],
        'security' => ['password_min_length' => 8, 'session_lifetime_minutes' => 120, 'max_login_attempts' => 5, 'require_strong_passwords' => true],
    ];

    public function __construct(private AuditLogger $audit) {}

    public function dashboard(): JsonResponse
    {
        $institutions = Institution::query()->toBase()
            ->selectRaw("COUNT(*) as total, SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active")
            ->first();
        $usersByRole = DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->join('users', 'users.id', '=', 'model_has_roles.model_id')
            ->where('model_has_roles.model_type', (new User)->getMorphClass())
            ->groupBy('roles.name')
            ->selectRaw('roles.name as role, COUNT(*) as total')
            ->pluck('total', 'role');
        $subscriptions = Subscription::query()->toBase()
            ->where('status', 'active')
            ->selectRaw('COUNT(*) as active, SUM(CASE WHEN ends_at BETWEEN ? AND ? THEN 1 ELSE 0 END) as expiring', [now()->toDateString(), now()->addDays(30)->toDateString()])
            ->first();
        $attempts = TestAttempt::query()->toBase()
            ->selectRaw("SUM(CASE WHEN started_at >= ? THEN 1 ELSE 0 END) as today, SUM(CASE WHEN status = 'in_progress' AND expires_at > ? THEN 1 ELSE 0 END) as active", [now()->startOfDay(), now()])
            ->first();

        return response()->json(['data' => [
            'institutions' => [
                'total' => (int) $institutions->total,
                'active' => (int) $institutions->active,
            ],
            'users' => collect(UserRole::values())->mapWithKeys(fn (string $role) => [$role => (int) ($usersByRole[$role] ?? 0)]),
            'subscriptions' => [
                'active' => (int) $subscriptions->active,
                'expiring_30_days' => (int) $subscriptions->expiring,
            ],
            'tests' => EduTest::query()->count(),
            'attempts_today' => (int) $attempts->today,
            'active_attempts' => (int) $attempts->active,
            'recent_institutions' => Institution::query()->latest()->limit(5)->get(['id', 'name', 'code', 'status', 'created_at']),
        ]]);
    }

    /**
     * Daily attempt/result volume and per-institution activity for the last N days.
     */
    public function analytics(Request $request): JsonResponse
    {
        $days = min(max($request->integer('days', 30), 7), 180);
        $since = now()->subDays($days - 1)->startOfDay();

        $daily = Result::query()
            ->where('created_at', '>=', $since)
            ->selectRaw('DATE(created_at) as day, COUNT(*) as results, AVG(percentage) as average_percentage')
            ->groupBy('day')
            ->orderBy('day')
            ->get()
            ->map(fn ($row) => [
                'day' => (string) $row->day,
                'results' => (int) $row->results,
                'average_percentage' => round((float) $row->average_percentage, 2),
            ]);

        $byInstitution = Institution::query()
            ->withCount(['users'])
            ->addSelect(['results_count' => Result::query()->withoutGlobalScopes()
                ->selectRaw('COUNT(*)')
                ->whereColumn('results.institution_id', 'institutions.id')
                ->where('results.created_at', '>=', $since)])
            ->orderByDesc('results_count')
            ->limit(10)
            ->get(['id', 'name', 'code'])
            ->map(fn (Institution $institution) => [
                'id' => $institution->id,
                'name' => $institution->name,
                'users_count' => (int) $institution->users_count,
                'results_count' => (int) $institution->results_count,
            ]);

        return response()->json(['data' => ['days' => $days, 'daily' => $daily, 'by_institution' => $byInstitution]]);
    }

    public function health(): JsonResponse
    {
        $checks = [];

        $checks['database'] = $this->check(fn () => DB::select('select 1'));
        $checks['cache'] = $this->check(function () {
            Cache::put('health:ping', 'pong', 10);

            return Cache::get('health:ping') === 'pong' ?: throw new \RuntimeException('Cache read-back failed');
        });

        $pendingJobs = $this->safeCount('jobs');
        $failedJobs = $this->safeCount('failed_jobs');

        $healthy = collect($checks)->every(fn (array $check) => $check['ok']);

        return response()->json(['data' => [
            'status' => $healthy ? 'ok' : 'degraded',
            'checks' => $checks,
            'queue' => ['connection' => config('queue.default'), 'pending_jobs' => $pendingJobs, 'failed_jobs' => $failedJobs],
            'runtime' => [
                'php' => PHP_VERSION,
                'laravel' => app()->version(),
                'environment' => app()->environment(),
                'database_driver' => DB::connection()->getDriverName(),
                'cache_store' => config('cache.default'),
                'session_driver' => config('session.driver'),
            ],
            'checked_at' => now()->toIso8601String(),
        ]], $healthy ? 200 : 503);
    }

    public function auditLogs(Request $request): AnonymousResourceCollection
    {
        return AuditLogResource::collection(ListQuery::paginate(
            AuditLog::query()->with('actor'),
            $request,
            searchable: ['action', 'entity_type'],
            sortable: ['created_at', 'action'],
            filterable: ['institution_id' => 'institution_id', 'action' => 'action', 'actor_id' => 'actor_id'],
        ));
    }

    public function settings(string $group): JsonResponse
    {
        abort_unless(array_key_exists($group, self::SETTING_DEFAULTS), 404);

        return response()->json(['data' => PlatformSetting::getGroup($group, self::SETTING_DEFAULTS[$group])]);
    }

    public function updateSettings(Request $request, string $group): JsonResponse
    {
        abort_unless(array_key_exists($group, self::SETTING_DEFAULTS), 404);

        $rules = $group === 'general'
            ? [
                'platform_name' => ['required', 'string', 'max:255'],
                'support_email' => ['nullable', 'email'],
                'default_locale' => ['required', Rule::in(['uz', 'ru', 'en'])],
                'maintenance_message' => ['nullable', 'string', 'max:500'],
            ]
            : [
                'password_min_length' => ['required', 'integer', 'between:8,64'],
                'session_lifetime_minutes' => ['required', 'integer', 'between:5,1440'],
                'max_login_attempts' => ['required', 'integer', 'between:3,20'],
                'require_strong_passwords' => ['required', 'boolean'],
            ];

        $value = $request->validate($rules);
        PlatformSetting::query()->updateOrCreate(['key' => $group], ['value' => $value]);
        SecurityPolicy::forget();
        $this->audit->record('platform.settings_updated', null, ['group' => $group]);

        return response()->json(['data' => PlatformSetting::getGroup($group, self::SETTING_DEFAULTS[$group])]);
    }

    /**
     * @return array{ok: bool, latency_ms: float, error?: string}
     */
    private function check(callable $probe): array
    {
        $started = microtime(true);

        try {
            $probe();

            return ['ok' => true, 'latency_ms' => round((microtime(true) - $started) * 1000, 2)];
        } catch (Throwable $exception) {
            report($exception);

            return ['ok' => false, 'latency_ms' => round((microtime(true) - $started) * 1000, 2), 'error' => class_basename($exception)];
        }
    }

    private function safeCount(string $table): ?int
    {
        try {
            return DB::table($table)->count();
        } catch (Throwable) {
            return null;
        }
    }
}
