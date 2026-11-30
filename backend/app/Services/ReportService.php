<?php

namespace App\Services;

use App\Models\EduTest;
use App\Models\Group;
use App\Models\Result;
use App\Models\StudentEnrollment;
use App\Models\Subject;
use App\Models\TestAttempt;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Report data shared by the JSON analytics endpoints and the PDF reports.
 * All queries run inside the authenticated user's tenant scope.
 */
class ReportService
{
    public function __construct(private RankingService $rankings) {}

    /**
     * Item analysis from attempt snapshots: how often each question was answered correctly.
     *
     * @return Collection<int, array{question_id: int, prompt: string, seen: int, answered: int, correct: int, correct_rate: float}>
     */
    public function questionAnalytics(EduTest $test): Collection
    {
        $stats = [];

        TestAttempt::query()
            ->where('test_id', $test->id)
            ->where('status', '!=', 'in_progress')
            ->with('responses')
            ->chunkById(200, function ($attempts) use (&$stats) {
                foreach ($attempts as $attempt) {
                    $responses = $attempt->responses->keyBy('question_id');

                    foreach ($attempt->question_snapshot as $item) {
                        $id = (int) $item['question_id'];
                        $stats[$id] ??= ['question_id' => $id, 'prompt' => $item['prompt'], 'seen' => 0, 'answered' => 0, 'correct' => 0];
                        $stats[$id]['seen']++;
                        $selected = collect($responses->get($id)?->selected_option_ids ?? [])->map(fn ($v) => (int) $v)->sort()->values()->all();

                        if ($selected !== []) {
                            $stats[$id]['answered']++;
                            $expected = collect($item['correct_option_ids'])->map(fn ($v) => (int) $v)->sort()->values()->all();

                            if ($selected === $expected) {
                                $stats[$id]['correct']++;
                            }
                        }
                    }
                }
            });

        return collect($stats)->map(fn (array $row) => [
            ...$row,
            'correct_rate' => $row['seen'] > 0 ? round($row['correct'] / $row['seen'] * 100, 2) : 0.0,
        ])->sortBy('correct_rate')->values();
    }

    /**
     * @return array<string, mixed>
     */
    public function testReport(EduTest $test): array
    {
        $results = Result::query()->where('test_id', $test->id)->with('student')->orderByDesc('percentage')->get();

        return [
            'test' => $test->loadMissing(['subject', 'author']),
            'results' => $results,
            'summary' => $this->summarize($results, $test->pass_percentage),
            'analytics' => $this->questionAnalytics($test),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function studentReport(User $student): array
    {
        $results = Result::query()->where('student_id', $student->id)->with('test.subject')->latest()->get();

        return [
            'student' => $student->load(['enrollments' => fn ($query) => $query->where('status', 'active')->with('group')]),
            'results' => $results,
            'summary' => $this->summarize($results),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function groupReport(Group $group): array
    {
        $studentIds = StudentEnrollment::query()->where('group_id', $group->id)->where('status', 'active')->pluck('student_id');
        $perStudent = Result::query()
            ->whereIn('student_id', $studentIds)
            ->groupBy('student_id')
            ->selectRaw('student_id, COUNT(*) as tests, AVG(percentage) as average, MAX(percentage) as best')
            ->toBase()
            ->get()
            ->keyBy('student_id');

        $students = User::query()->whereIn('id', $studentIds)->orderBy('name')->get(['id', 'name', 'student_number'])
            ->map(fn (User $student) => [
                'name' => $student->name,
                'student_number' => $student->student_number,
                'tests' => (int) ($perStudent[$student->id]->tests ?? 0),
                'average' => round((float) ($perStudent[$student->id]->average ?? 0), 2),
                'best' => round((float) ($perStudent[$student->id]->best ?? 0), 2),
            ]);

        return [
            'group' => $group->loadMissing(['direction', 'academicYear']),
            'students' => $students,
            'summary' => $this->summarizeQuery(Result::query()->whereIn('student_id', $studentIds)),
            'ranking' => $this->rankings->rank((int) $group->institution_id, $group->id, null, null, 10),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function institutionReport(int $institutionId): array
    {
        // Aggregated in SQL so memory stays flat however many results the tenant has.
        // Deleted tests still count towards their subject, as their results remain.
        $bySubject = Subject::query()
            ->leftJoin('tests', 'tests.subject_id', '=', 'subjects.id')
            ->leftJoin('results', 'results.test_id', '=', 'tests.id')
            ->groupBy('subjects.id', 'subjects.name')
            ->orderBy('subjects.name')
            ->selectRaw('subjects.name, COUNT(results.id) as results, AVG(results.percentage) as average')
            ->toBase()
            ->get()
            ->map(fn (object $row) => ['name' => (string) $row->name, 'results' => (int) $row->results, 'average' => round((float) $row->average, 2)]);

        return [
            'summary' => $this->summarizeQuery(Result::query()),
            'by_subject' => $bySubject,
            'ranking' => $this->rankings->rank($institutionId, null, null, null, 20),
            'tests' => EduTest::query()->count(),
            'students_tested' => Result::query()->distinct()->count('student_id'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function teacherReport(User $teacher): array
    {
        $tests = EduTest::query()
            ->where(fn ($query) => $query->where('created_by', $teacher->id)->orWhereIn('subject_id', $teacher->taughtSubjectIds()))
            ->with('subject')
            ->withCount('results')
            ->withAvg('results as average_percentage', 'percentage')
            ->orderByDesc('created_at')
            ->get();

        return [
            'teacher' => $teacher,
            'tests' => $tests,
            'summary' => $this->summarizeQuery(Result::query()->whereIn('test_id', $tests->pluck('id'))),
        ];
    }

    /**
     * Same shape as summarize(), computed by the database instead of loading every result.
     *
     * @param  Builder<Result>  $query  An unordered, ungrouped results query.
     * @return array{count: int, average: float, best: float, worst: float, passed: null}
     */
    private function summarizeQuery(Builder $query): array
    {
        $row = $query->toBase()
            ->selectRaw('COUNT(*) as total, AVG(percentage) as average, MAX(percentage) as best, MIN(percentage) as worst')
            ->first();

        return [
            'count' => (int) ($row->total ?? 0),
            'average' => round((float) ($row->average ?? 0), 2),
            'best' => round((float) ($row->best ?? 0), 2),
            'worst' => round((float) ($row->worst ?? 0), 2),
            'passed' => null,
        ];
    }

    /**
     * @param  Collection<int, Result>  $results
     * @return array{count: int, average: float, best: float, worst: float, passed: ?int}
     */
    private function summarize(Collection $results, ?int $passPercentage = null): array
    {
        return [
            'count' => $results->count(),
            'average' => round((float) $results->avg('percentage'), 2),
            'best' => round((float) $results->max('percentage'), 2),
            'worst' => round((float) $results->min('percentage'), 2),
            'passed' => $passPercentage === null ? null : $results->filter(fn ($result) => $result->percentage >= $passPercentage)->count(),
        ];
    }
}
