<?php

namespace App\Http\Controllers\Api\V1\Teacher;

use App\Enums\PlanFeature;
use App\Http\Controllers\Controller;
use App\Http\Resources\AttemptResource;
use App\Http\Resources\CatalogResource;
use App\Http\Resources\ResultResource;
use App\Models\EduTest;
use App\Models\Group;
use App\Models\Question;
use App\Models\Result;
use App\Models\StudentEnrollment;
use App\Models\Subject;
use App\Models\TestAttempt;
use App\Models\User;
use App\Services\PlanLimits;
use App\Services\RankingService;
use App\Services\ReportService;
use App\Support\ListQuery;
use App\Support\Spreadsheet\Xlsx;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Teacher dashboard, subjects, groups, results and analytics, limited to the
 * subjects the teacher is assigned to and the tests they authored.
 */
class WorkspaceController extends Controller
{
    public function dashboard(Request $request): JsonResponse
    {
        $user = $request->user();
        $subjectIds = $user->taughtSubjectIds();
        $tests = $this->visibleTests($user, $subjectIds);
        $results = Result::query()->whereIn('test_id', (clone $tests)->select('id'));
        $testsByStatus = (clone $tests)->toBase()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $resultStats = (clone $results)->toBase()->selectRaw('COUNT(*) as total, AVG(percentage) as average')->first();

        return response()->json(['data' => [
            'subjects' => count($subjectIds),
            'groups' => count($this->groupIds($user, $subjectIds)),
            'questions' => Question::query()->whereIn('subject_id', $subjectIds)->count(),
            'tests' => [
                'total' => (int) $testsByStatus->sum(),
                'published' => (int) ($testsByStatus['published'] ?? 0),
                'draft' => (int) ($testsByStatus['draft'] ?? 0),
            ],
            'active_attempts' => TestAttempt::query()->whereIn('test_id', (clone $tests)->select('id'))
                ->where('status', 'in_progress')->where('expires_at', '>', now())->count(),
            'results' => (int) $resultStats->total,
            'average_percentage' => round((float) $resultStats->average, 2),
            'recent_results' => ResultResource::collection((clone $results)->with(['test', 'student'])->latest()->limit(8)->get()),
            'upcoming_tests' => (clone $tests)->where('status', 'published')->where('starts_at', '>', now())
                ->orderBy('starts_at')->limit(5)->get(['id', 'title', 'starts_at', 'ends_at']),
        ]]);
    }

    public function subjects(Request $request): AnonymousResourceCollection
    {
        return CatalogResource::collection(
            Subject::query()->whereIn('id', $request->user()->taughtSubjectIds())->withCount('questions')->orderBy('name')->get(),
        );
    }

    public function groups(Request $request): AnonymousResourceCollection
    {
        return CatalogResource::collection(
            Group::query()
                ->whereIn('id', $this->groupIds($request->user()))
                ->with(['direction', 'academicYear'])
                ->withCount(['enrollments' => fn (Builder $query) => $query->where('status', 'active')])
                ->orderBy('name')
                ->get(),
        );
    }

    public function groupStudents(Request $request, Group $group): JsonResponse
    {
        abort_unless(in_array($group->id, $this->groupIds($request->user()), true), 403);

        $students = User::query()
            ->whereIn('id', StudentEnrollment::query()->where('group_id', $group->id)->where('status', 'active')->select('student_id'))
            ->withAvg('results as average_percentage', 'percentage')
            ->withCount('results')
            ->orderBy('name')
            ->get(['id', 'name', 'student_number', 'email']);

        return response()->json(['data' => $students->map(fn (User $student) => [
            'id' => $student->id,
            'name' => $student->name,
            'student_number' => $student->student_number,
            'results_count' => (int) $student->results_count,
            'average_percentage' => round((float) $student->average_percentage, 2),
        ])]);
    }

    public function activeAttempts(Request $request): AnonymousResourceCollection
    {
        return AttemptResource::collection(ListQuery::paginate(
            TestAttempt::query()
                ->with(['test', 'student'])
                ->withCount('responses')
                ->whereIn('test_id', $this->visibleTests($request->user())->select('id'))
                ->where('status', 'in_progress')
                ->where('expires_at', '>', now()),
            $request,
            sortable: ['started_at', 'expires_at'],
            filterable: ['test_id' => 'test_id'],
            defaultSort: '-started_at',
        ));
    }

    public function results(Request $request): AnonymousResourceCollection
    {
        return ResultResource::collection(ListQuery::paginate(
            $this->resultQuery($request),
            $request,
            sortable: ['percentage', 'score', 'created_at'],
            filterable: $this->resultFilters(),
        ));
    }

    public function exportResults(Request $request, PlanLimits $limits): StreamedResponse
    {
        $limits->ensureFeature((int) $request->user()->institution_id, PlanFeature::ExcelImport);

        $rows = ListQuery::apply($this->resultQuery($request), $request, filterable: $this->resultFilters(), defaultSort: '-created_at')
            ->lazy()
            ->map(fn (Result $result) => [
                $result->student?->name,
                $result->student?->student_number,
                $result->test?->title,
                $result->score,
                $result->percentage,
                $result->correct_answers,
                $result->incorrect_answers,
                $result->unanswered_answers,
                $result->created_at?->toDateTimeString(),
            ]);

        return Xlsx::download('results.xlsx', 'Results', ['Student', 'Student number', 'Test', 'Score', 'Percentage', 'Correct', 'Incorrect', 'Unanswered', 'Submitted at'], $rows);
    }

    /**
     * Per-student averages across the teacher's tests.
     */
    public function studentPerformance(Request $request): JsonResponse
    {
        $rows = Result::query()
            ->whereIn('results.test_id', $this->visibleTests($request->user())->select('id'))
            ->when($request->integer('group_id'), fn ($query, $groupId) => $query->whereIn('results.student_id', StudentEnrollment::query()
                ->where('group_id', $groupId)->where('status', 'active')->select('student_id')))
            ->join('users', 'users.id', '=', 'results.student_id')
            ->groupBy('results.student_id', 'users.name', 'users.student_number')
            ->selectRaw('results.student_id, users.name, users.student_number, COUNT(*) as results_count, AVG(results.percentage) as average_percentage, MAX(results.percentage) as best_percentage, MIN(results.percentage) as worst_percentage')
            ->orderByDesc('average_percentage')
            ->toBase()
            ->get();

        return response()->json(['data' => $rows->map(fn ($row) => [
            'student_id' => (int) $row->student_id,
            'name' => $row->name,
            'student_number' => $row->student_number,
            'results_count' => (int) $row->results_count,
            'average_percentage' => round((float) $row->average_percentage, 2),
            'best_percentage' => round((float) $row->best_percentage, 2),
            'worst_percentage' => round((float) $row->worst_percentage, 2),
        ])]);
    }

    /**
     * Item analysis for one test: how often each question was answered correctly,
     * computed from the attempt snapshots (the questions students actually saw).
     */
    public function questionAnalytics(EduTest $test, ReportService $reports): JsonResponse
    {
        Gate::authorize('view', $test);

        return response()->json(['data' => $reports->questionAnalytics($test)]);
    }

    public function rankings(Request $request, RankingService $rankings): JsonResponse
    {
        $groupId = $request->integer('group_id') ?: null;
        abort_if($groupId !== null && ! in_array($groupId, $this->groupIds($request->user()), true), 403);

        return response()->json(['data' => $rankings->rank(
            (int) $request->user()->institution_id,
            $groupId,
            $request->integer('subject_id') ?: null,
        )]);
    }

    /**
     * @param  list<int>|null  $subjectIds  the teacher's taught subjects, when already loaded
     */
    private function visibleTests(User $user, ?array $subjectIds = null): Builder
    {
        $subjectIds ??= $user->taughtSubjectIds();

        return EduTest::query()->where(fn ($query) => $query
            ->where('created_by', $user->id)
            ->orWhereIn('subject_id', $subjectIds));
    }

    /**
     * Groups the teacher is assigned to explicitly, plus groups whose direction includes a taught subject.
     *
     * @return list<int>
     */
    private function groupIds(User $user, ?array $subjectIds = null): array
    {
        $subjectIds ??= $user->taughtSubjectIds();
        $explicit = $user->taughtGroupIds();
        $viaSubjects = Group::query()
            ->whereHas('direction.subjects', fn ($query) => $query->whereIn('subjects.id', $subjectIds))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        return array_values(array_unique([...$explicit, ...$viaSubjects]));
    }

    private function resultQuery(Request $request): Builder
    {
        return Result::query()
            ->with(['test', 'student'])
            ->whereIn('test_id', $this->visibleTests($request->user())->select('id'));
    }

    /**
     * @return array<string, string|Closure>
     */
    private function resultFilters(): array
    {
        return [
            'test_id' => 'test_id',
            'student_id' => 'student_id',
            'group_id' => fn ($query, $groupId) => $query->whereIn('student_id', StudentEnrollment::query()
                ->where('group_id', (int) $groupId)->where('status', 'active')->select('student_id')),
        ];
    }
}
