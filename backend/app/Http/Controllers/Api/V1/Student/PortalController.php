<?php

namespace App\Http\Controllers\Api\V1\Student;

use App\Http\Controllers\Controller;
use App\Http\Resources\AttemptResource;
use App\Http\Resources\ResultResource;
use App\Http\Resources\TestResource;
use App\Models\EduTest;
use App\Models\InstitutionSetting;
use App\Models\Result;
use App\Models\TestAttempt;
use App\Services\RankingService;
use App\Services\TestAttemptService;
use App\Support\ListQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PortalController extends Controller
{
    public function dashboard(Request $request): JsonResponse
    {
        $student = $request->user();
        $results = Result::query()->where('student_id', $student->id);

        return response()->json(['data' => [
            'available_tests' => $this->available($request)->count(),
            'in_progress' => TestAttempt::query()->where('student_id', $student->id)->where('status', 'in_progress')
                ->where('expires_at', '>', now())->with('test')->get()
                ->map(fn (TestAttempt $attempt) => ['id' => $attempt->id, 'test' => $attempt->test?->title, 'expires_at' => $attempt->expires_at->toIso8601String()]),
            'tests_taken' => (clone $results)->count(),
            'average_percentage' => round((float) (clone $results)->avg('percentage'), 2),
            'best_percentage' => round((float) (clone $results)->max('percentage'), 2),
            'recent_results' => ResultResource::collection((clone $results)->with('test')->latest()->limit(5)->get()),
            'groups' => $student->enrollments()->where('status', 'active')->with('group')->get()->map(fn ($enrollment) => $enrollment->group?->only(['id', 'name']))->filter()->values(),
        ]]);
    }

    /**
     * Published tests assigned to the student (directly or via a group) that are not closed by date.
     */
    public function tests(Request $request): AnonymousResourceCollection
    {
        return TestResource::collection(ListQuery::paginate(
            $this->available($request)
                ->with('subject')
                ->withCount(['attempts as my_attempts_count' => fn (Builder $query) => $query->where('student_id', $request->user()->id)]),
            $request,
            searchable: ['title'],
            sortable: ['starts_at', 'ends_at', 'title'],
            filterable: ['subject_id' => 'subject_id'],
            defaultSort: 'ends_at',
        ));
    }

    public function attempts(Request $request): AnonymousResourceCollection
    {
        return AttemptResource::collection(ListQuery::paginate(
            TestAttempt::query()->where('student_id', $request->user()->id)->with('test')->withCount('responses'),
            $request,
            sortable: ['started_at'],
            filterable: ['status' => 'status', 'test_id' => 'test_id'],
            defaultSort: '-started_at',
        ));
    }

    public function results(Request $request): AnonymousResourceCollection
    {
        return ResultResource::collection(ListQuery::paginate(
            Result::query()->where('student_id', $request->user()->id)->with('test'),
            $request,
            sortable: ['created_at', 'percentage'],
            filterable: ['test_id' => 'test_id'],
        ));
    }

    /**
     * Result with per-question breakdown, when the test allows students to review results.
     * Correct option IDs are never included.
     */
    public function showResult(Request $request, Result $result, TestAttemptService $engine): JsonResponse
    {
        abort_unless((int) $result->student_id === (int) $request->user()->id, 404);

        $result->load(['test', 'attempt']);
        $settings = InstitutionSetting::query()->value('settings') ?? [];
        $reviewAllowed = (bool) ($result->test?->show_results ?? false) && (bool) ($settings['allow_result_review'] ?? true);

        return response()->json([
            'data' => new ResultResource($result),
            'breakdown' => $reviewAllowed ? $engine->breakdown($result->attempt) : null,
        ]);
    }

    public function rankings(Request $request, RankingService $rankings): JsonResponse
    {
        $settings = InstitutionSetting::query()->value('settings') ?? [];
        abort_unless((bool) ($settings['ranking_visible_to_students'] ?? true), 403, 'Rankings are hidden by your institution.');

        $student = $request->user();
        $groupId = $request->boolean('group') ? ($student->activeGroupIds()[0] ?? null) : null;
        $rows = $rankings->rank((int) $student->institution_id, $groupId, null, null, 500);

        return response()->json(['data' => [
            'top' => $rows->take(50)->map(fn (array $row) => collect($row)->except('student_number')->all())->values(),
            'me' => $rows->firstWhere('student_id', $student->id),
            'scope' => $groupId ? 'group' : 'institution',
        ]]);
    }

    public function notifications(Request $request): JsonResponse
    {
        $page = $request->user()->notifications()->latest()->paginate(20);

        return response()->json($page);
    }

    public function markNotificationsRead(Request $request): JsonResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return response()->json(['message' => 'Notifications marked as read.']);
    }

    private function available(Request $request): Builder
    {
        return EduTest::query()
            ->availableTo($request->user())
            ->where(fn (Builder $query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()));
    }
}
