<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\PlanFeature;
use App\Enums\TestStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\AttemptResource;
use App\Http\Resources\ResultResource;
use App\Http\Resources\TestResource;
use App\Models\EduTest;
use App\Models\Group;
use App\Models\Result;
use App\Models\StudentEnrollment;
use App\Models\Subject;
use App\Models\TestAttempt;
use App\Services\AuditLogger;
use App\Services\PlanLimits;
use App\Services\RankingService;
use App\Support\ListQuery;
use App\Support\Spreadsheet\Xlsx;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Institution-wide view of tests, live attempts, results, rankings and reports.
 */
class AssessmentController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function tests(Request $request): AnonymousResourceCollection
    {
        return TestResource::collection(ListQuery::paginate(
            EduTest::query()->with(['subject', 'author'])->withCount(['attempts', 'results']),
            $request,
            searchable: ['title'],
            sortable: ['title', 'created_at', 'starts_at', 'status'],
            filterable: ['status' => 'status', 'subject_id' => 'subject_id', 'created_by' => 'created_by'],
        ));
    }

    public function showTest(EduTest $test): TestResource
    {
        return new TestResource($test->load(['subject', 'author', 'assignments.group', 'assignments.student'])->loadCount(['attempts', 'results']));
    }

    /**
     * Administrative status change (e.g. close a running test or archive an old one).
     */
    public function updateTestStatus(Request $request, EduTest $test): TestResource
    {
        $data = $request->validate(['status' => ['required', 'in:'.implode(',', [TestStatus::Closed->value, TestStatus::Archived->value, TestStatus::Published->value])]]);

        $test->update(['status' => $data['status']]);
        $this->audit->record('test.status_changed', $test, $data);

        return new TestResource($test->load(['subject', 'author']));
    }

    /**
     * Attempts currently in progress, for live monitoring.
     */
    public function monitoring(Request $request): AnonymousResourceCollection
    {
        return AttemptResource::collection(ListQuery::paginate(
            TestAttempt::query()
                ->with(['test', 'student'])
                ->withCount('responses')
                ->where('status', 'in_progress')
                ->where('expires_at', '>', now()),
            $request,
            sortable: ['started_at', 'expires_at', 'last_activity_at'],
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

        $query = ListQuery::apply($this->resultQuery($request), $request, filterable: $this->resultFilters(), defaultSort: '-created_at');

        $rows = $query->lazy()->map(fn (Result $result) => [
            $result->student?->name,
            $result->student?->student_number,
            $result->test?->title,
            $result->score,
            $result->percentage,
            $result->correct_answers,
            $result->incorrect_answers,
            $result->unanswered_answers,
            gmdate('H:i:s', $result->elapsed_seconds),
            $result->created_at?->toDateTimeString(),
        ]);

        return Xlsx::download('results.xlsx', 'Results', ['Student', 'Student number', 'Test', 'Score', 'Percentage', 'Correct', 'Incorrect', 'Unanswered', 'Duration', 'Submitted at'], $rows);
    }

    public function rankings(Request $request, RankingService $rankings): JsonResponse
    {
        $data = $request->validate([
            'group_id' => ['nullable', 'integer'],
            'subject_id' => ['nullable', 'integer'],
            'period' => ['nullable', 'in:week,month,all'],
        ]);

        $since = match ($data['period'] ?? 'all') {
            'week' => now()->startOfWeek(),
            'month' => now()->startOfMonth(),
            default => null,
        };

        return response()->json(['data' => $rankings->rank(
            (int) $request->user()->institution_id,
            isset($data['group_id']) ? (int) $data['group_id'] : null,
            isset($data['subject_id']) ? (int) $data['subject_id'] : null,
            $since,
        )]);
    }

    /**
     * Aggregated performance per group and per subject.
     */
    public function reports(Request $request): JsonResponse
    {
        $institutionId = (int) $request->user()->institution_id;

        $bySubject = Subject::query()
            ->leftJoin('tests', fn ($join) => $join->on('tests.subject_id', '=', 'subjects.id')->whereNull('tests.deleted_at'))
            ->leftJoin('results', 'results.test_id', '=', 'tests.id')
            ->groupBy('subjects.id', 'subjects.name')
            ->orderBy('subjects.name')
            ->selectRaw('subjects.id, subjects.name, COUNT(results.id) as results_count, AVG(results.percentage) as average_percentage')
            ->toBase()
            ->get();

        $byGroup = Group::query()
            ->join('student_enrollments', fn ($join) => $join->on('student_enrollments.group_id', '=', 'groups.id')->where('student_enrollments.status', 'active'))
            ->leftJoin('results', fn ($join) => $join->on('results.student_id', '=', 'student_enrollments.student_id')->where('results.institution_id', $institutionId))
            ->groupBy('groups.id', 'groups.name')
            ->orderBy('groups.name')
            ->selectRaw('groups.id, groups.name, COUNT(DISTINCT student_enrollments.student_id) as students_count, COUNT(results.id) as results_count, AVG(results.percentage) as average_percentage')
            ->toBase()
            ->get();

        $distribution = Result::query()
            ->selectRaw('CASE WHEN percentage >= 86 THEN \'excellent\' WHEN percentage >= 71 THEN \'good\' WHEN percentage >= 56 THEN \'satisfactory\' ELSE \'unsatisfactory\' END as band, COUNT(*) as total')
            ->groupBy('band')
            ->pluck('total', 'band');

        $format = fn ($row) => [
            ...collect((array) $row)->except('average_percentage')->map(fn ($value, $key) => str_ends_with($key, '_count') || $key === 'id' ? (int) $value : $value)->all(),
            'average_percentage' => round((float) $row->average_percentage, 2),
        ];

        return response()->json(['data' => [
            'by_subject' => $bySubject->map($format),
            'by_group' => $byGroup->map($format),
            'distribution' => collect(['excellent', 'good', 'satisfactory', 'unsatisfactory'])->mapWithKeys(fn ($band) => [$band => (int) ($distribution[$band] ?? 0)]),
            'totals' => [
                'results' => Result::query()->count(),
                'average_percentage' => round((float) Result::query()->avg('percentage'), 2),
                'students_tested' => (int) Result::query()->distinct()->count(DB::raw('student_id')),
            ],
        ]]);
    }

    private function resultQuery(Request $request): Builder
    {
        return Result::query()->with(['test', 'student']);
    }

    /**
     * @return array<string, string|Closure>
     */
    private function resultFilters(): array
    {
        return [
            'test_id' => 'test_id',
            'student_id' => 'student_id',
            'subject_id' => fn ($query, $subjectId) => $query->whereHas('test', fn ($test) => $test->where('subject_id', (int) $subjectId)),
            'group_id' => fn ($query, $groupId) => $query->whereIn('student_id', StudentEnrollment::query()
                ->where('group_id', (int) $groupId)->where('status', 'active')->select('student_id')),
            'from' => fn ($query, $date) => $query->whereDate('created_at', '>=', (string) $date),
            'to' => fn ($query, $date) => $query->whereDate('created_at', '<=', (string) $date),
        ];
    }
}
