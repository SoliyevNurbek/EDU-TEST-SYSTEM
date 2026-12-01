<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\AuditLogResource;
use App\Http\Resources\InstitutionResource;
use App\Models\AuditLog;
use App\Models\EduTest;
use App\Models\InstitutionSetting;
use App\Models\Result;
use App\Models\Subject;
use App\Models\TestAttempt;
use App\Services\AuditLogger;
use App\Services\PlanLimits;
use App\Support\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * Institution-level dashboard, settings and audit trail for admins.
 */
class InstitutionAdminController extends Controller
{
    /**
     * @var array<string, mixed>
     */
    private const SETTING_DEFAULTS = [
        'default_test_duration' => 30,
        'default_pass_percentage' => 60,
        'allow_result_review' => true,
        'ranking_visible_to_students' => true,
    ];

    public function __construct(private AuditLogger $audit) {}

    public function dashboard(Request $request, PlanLimits $limits): JsonResponse
    {
        $institutionId = (int) $request->user()->institution_id;
        $since = now()->subDays(29)->startOfDay();
        $usage = $limits->summary($institutionId);
        $daily = Result::query()
            ->where('created_at', '>=', $since)
            ->selectRaw('DATE(created_at) as day, COUNT(*) as results, AVG(percentage) as average_percentage')
            ->groupBy('day')
            ->orderBy('day')
            ->get()
            ->map(fn ($row) => [
                'day' => (string) $row->day,
                'results' => (int) $row->results,
                'average_percentage' => (float) $row->average_percentage,
            ]);
        $resultCount = $daily->sum('results');

        return response()->json(['data' => [
            'students' => $usage['limits'][PlanLimits::STUDENTS]['used'],
            'teachers' => $usage['limits'][PlanLimits::TEACHERS]['used'],
            'groups' => $usage['limits'][PlanLimits::GROUPS]['used'],
            'subjects' => Subject::query()->count(),
            'tests' => [
                'total' => $usage['limits'][PlanLimits::TESTS]['used'],
                'published' => EduTest::query()->where('status', 'published')->count(),
            ],
            'active_attempts' => TestAttempt::query()->where('status', 'in_progress')->where('expires_at', '>', now())->count(),
            'results_30_days' => $resultCount,
            // The 30-day average is the result-weighted mean of the daily averages.
            'average_percentage_30_days' => $resultCount > 0 ? round($daily->sum(fn (array $day) => $day['average_percentage'] * $day['results']) / $resultCount, 2) : 0.0,
            'daily' => $daily->map(fn (array $day) => [...$day, 'average_percentage' => round($day['average_percentage'], 2)]),
            'subscription' => $request->user()->institution->activeSubscription?->load('plan')->only(['status', 'starts_at', 'ends_at', 'plan']),
            'usage' => $usage,
        ]]);
    }

    public function settings(Request $request): JsonResponse
    {
        $institution = $request->user()->institution;
        $settings = InstitutionSetting::query()->firstOrCreate([], ['settings' => []]);

        return response()->json(['data' => [
            'institution' => new InstitutionResource($institution),
            'settings' => array_replace(self::SETTING_DEFAULTS, $settings->settings ?? []),
        ]]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'institution.name' => ['required', 'string', 'max:255'],
            'institution.email' => ['nullable', 'email', 'max:255'],
            'institution.phone' => ['nullable', 'string', 'max:32'],
            'institution.address' => ['nullable', 'string', 'max:255'],
            'institution.timezone' => ['required', 'timezone'],
            'institution.locale' => ['required', Rule::in(['uz', 'ru', 'en'])],
            'settings.default_test_duration' => ['required', 'integer', 'between:1,600'],
            'settings.default_pass_percentage' => ['required', 'integer', 'between:0,100'],
            'settings.allow_result_review' => ['required', 'boolean'],
            'settings.ranking_visible_to_students' => ['required', 'boolean'],
        ]);

        $institution = $request->user()->institution;
        $institution->update($data['institution']);
        InstitutionSetting::query()->updateOrCreate([], ['settings' => $data['settings']]);
        $this->audit->record('institution.settings_updated', $institution);

        return $this->settings($request);
    }

    public function auditLogs(Request $request): AnonymousResourceCollection
    {
        return AuditLogResource::collection(ListQuery::paginate(
            AuditLog::query()->with('actor'),
            $request,
            searchable: ['action', 'entity_type'],
            sortable: ['created_at', 'action'],
            filterable: ['action' => 'action', 'actor_id' => 'actor_id'],
        ));
    }
}
