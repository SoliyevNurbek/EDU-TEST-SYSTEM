<?php

namespace App\Http\Controllers\Api\V1\Teacher;

use App\Enums\TestStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Teacher\SaveTestRequest;
use App\Http\Resources\TestResource;
use App\Models\EduTest;
use App\Models\Question;
use App\Models\TestAssignment;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\PlanLimits;
use App\Services\TestNotifier;
use App\Support\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\ValidationException;

/**
 * Test builder, scheduling, publishing and assignment for teachers.
 */
class TestController extends Controller
{
    public function __construct(private AuditLogger $audit, private TestNotifier $notifier) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();

        return TestResource::collection(ListQuery::paginate(
            EduTest::query()
                ->with('subject')
                ->withCount(['attempts', 'results'])
                ->where(fn ($query) => $query->where('created_by', $user->id)->orWhereIn('subject_id', $user->taughtSubjectIds())),
            $request,
            searchable: ['title'],
            sortable: ['title', 'created_at', 'starts_at', 'status'],
            filterable: [
                'status' => 'status',
                'subject_id' => 'subject_id',
                'mine' => fn ($query, $value) => filter_var($value, FILTER_VALIDATE_BOOLEAN) ? $query->where('created_by', $user->id) : $query,
            ],
        ));
    }

    public function store(SaveTestRequest $request, PlanLimits $limits): JsonResponse
    {
        $test = DB::transaction(function () use ($request, $limits) {
            $limits->ensureCanAdd((int) $request->user()->institution_id, PlanLimits::TESTS);

            $test = EduTest::create([
                ...collect($request->validated())->except('question_ids')->all(),
                'created_by' => $request->user()->id,
                'status' => TestStatus::Draft,
            ]);
            $this->syncQuestions($test, $request->validated('question_ids', []));

            return $test;
        });

        $this->audit->record('test.created', $test);

        return (new TestResource($this->load($test)))->response()->setStatusCode(201);
    }

    public function show(EduTest $test): TestResource
    {
        Gate::authorize('view', $test);

        return new TestResource($this->load($test));
    }

    public function update(SaveTestRequest $request, EduTest $test): TestResource
    {
        Gate::authorize('update', $test);
        $this->ensureNoAttempts($test);

        DB::transaction(function () use ($request, $test) {
            $test->update(collect($request->validated())->except('question_ids')->all());

            if ($request->has('question_ids')) {
                $this->syncQuestions($test, $request->validated('question_ids', []));
            }
        });

        $this->audit->record('test.updated', $test);

        return new TestResource($this->load($test));
    }

    public function destroy(EduTest $test): JsonResponse
    {
        Gate::authorize('delete', $test);

        if ($test->attempts()->exists()) {
            $test->update(['status' => TestStatus::Archived]);
            $this->audit->record('test.archived', $test);

            return response()->json(['message' => 'The test has attempts, so it was archived instead of deleted.']);
        }

        $test->delete();
        $this->audit->record('test.deleted', $test);

        return response()->json(null, 204);
    }

    /**
     * Publishing requires questions to draw from and at least one assignee.
     */
    public function publish(EduTest $test): TestResource
    {
        Gate::authorize('update', $test);

        $available = $test->questions()->exists()
            || Question::query()->where('subject_id', $test->subject_id)->exists();

        if (! $available) {
            throw ValidationException::withMessages(['test' => 'Add questions to the test or to the subject question bank first.']);
        }

        if (! $test->assignments()->exists()) {
            throw ValidationException::withMessages(['test' => 'Assign the test to at least one group or student first.']);
        }

        $firstPublication = $test->published_at === null;
        $test->update(['status' => TestStatus::Published, 'published_at' => $test->published_at ?? now()]);
        $this->audit->record('test.published', $test);

        if ($firstPublication) {
            $this->notifier->published($test);
        }

        return new TestResource($this->load($test));
    }

    public function close(EduTest $test): TestResource
    {
        Gate::authorize('update', $test);

        $test->update(['status' => TestStatus::Closed]);
        $this->audit->record('test.closed', $test);

        return new TestResource($this->load($test));
    }

    /**
     * Assign the test to groups and/or individual students of the institution.
     */
    public function assign(Request $request, EduTest $test): TestResource
    {
        Gate::authorize('update', $test);
        $institutionId = (int) $request->user()->institution_id;

        $data = $request->validate([
            'group_ids' => ['array'],
            'group_ids.*' => ['integer', (new Exists('groups', 'id'))->where('institution_id', $institutionId)->whereNull('deleted_at')],
            'student_ids' => ['array'],
            'student_ids.*' => ['integer'],
        ]);

        $studentIds = collect($data['student_ids'] ?? [])->unique()->values();
        $validStudents = User::query()->forInstitution($institutionId)->role('student')->whereKey($studentIds)->count();

        if ($validStudents !== $studentIds->count()) {
            throw ValidationException::withMessages(['student_ids' => 'One or more students were not found in this institution.']);
        }

        DB::transaction(function () use ($test, $data, $studentIds) {
            foreach (array_unique($data['group_ids'] ?? []) as $groupId) {
                TestAssignment::query()->firstOrCreate(['test_id' => $test->id, 'group_id' => $groupId], ['institution_id' => $test->institution_id]);
            }

            foreach ($studentIds as $studentId) {
                TestAssignment::query()->firstOrCreate(['test_id' => $test->id, 'student_id' => $studentId], ['institution_id' => $test->institution_id]);
            }
        });

        $this->audit->record('test.assigned', $test, $data);

        return new TestResource($this->load($test));
    }

    public function unassign(EduTest $test, TestAssignment $assignment): TestResource
    {
        Gate::authorize('update', $test);
        abort_unless($assignment->test_id === $test->id, 404);

        $assignment->delete();
        $this->audit->record('test.unassigned', $test, ['assignment_id' => $assignment->id]);

        return new TestResource($this->load($test));
    }

    /**
     * @param  list<int>  $questionIds
     */
    private function syncQuestions(EduTest $test, array $questionIds): void
    {
        $test->questions()->sync(collect($questionIds)->values()->mapWithKeys(fn (int $id, int $index) => [
            $id => ['position' => $index + 1, 'institution_id' => $test->institution_id],
        ])->all());

        if ($questionIds !== []) {
            $test->update(['question_count' => count($questionIds)]);
        }
    }

    private function ensureNoAttempts(EduTest $test): void
    {
        if ($test->attempts()->exists()) {
            abort(409, 'Students have already taken this test; create a new test instead of editing it.');
        }
    }

    private function load(EduTest $test): EduTest
    {
        return $test->load(['subject', 'author', 'questions:id', 'assignments.group', 'assignments.student'])->loadCount(['attempts', 'results']);
    }
}
