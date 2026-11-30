<?php

namespace App\Services;

use App\Models\Result;
use App\Models\StudentEnrollment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Live rankings computed from stored results: students are ordered by their
 * average percentage (best attempt per test), ties broken by tests taken.
 */
class RankingService
{
    /**
     * @return Collection<int, array{rank: int, student_id: int, name: string, student_number: ?string, group: ?string, average_percentage: float, tests_taken: int, total_score: float}>
     */
    public function rank(int $institutionId, ?int $groupId = null, ?int $subjectId = null, ?Carbon $since = null, int $limit = 100): Collection
    {
        $best = Result::query()
            ->withoutGlobalScopes()
            ->where('results.institution_id', $institutionId)
            ->join('tests', 'tests.id', '=', 'results.test_id')
            ->when($subjectId, fn ($query) => $query->where('tests.subject_id', $subjectId))
            ->when($since, fn ($query) => $query->where('results.created_at', '>=', $since))
            ->when($groupId, fn ($query) => $query->whereIn('results.student_id', StudentEnrollment::query()
                ->withoutGlobalScopes()
                ->where('institution_id', $institutionId)
                ->where('group_id', $groupId)
                ->where('status', 'active')
                ->select('student_id')))
            ->groupBy('results.student_id', 'results.test_id')
            ->selectRaw('results.student_id, results.test_id, MAX(results.percentage) as best_percentage, MAX(results.score) as best_score');

        $rows = Result::query()
            ->withoutGlobalScopes()
            ->fromSub($best, 'best')
            ->join('users', 'users.id', '=', 'best.student_id')
            ->groupBy('best.student_id', 'users.name', 'users.student_number')
            ->selectRaw('best.student_id, users.name, users.student_number, AVG(best.best_percentage) as average_percentage, COUNT(*) as tests_taken, SUM(best.best_score) as total_score')
            ->orderByDesc('average_percentage')
            ->orderByDesc('tests_taken')
            ->orderBy('users.name')
            ->limit($limit)
            ->toBase()
            ->get();

        $groups = StudentEnrollment::query()
            ->withoutGlobalScopes()
            ->where('student_enrollments.institution_id', $institutionId)
            ->where('student_enrollments.status', 'active')
            ->whereIn('student_id', $rows->pluck('student_id'))
            ->join('groups', 'groups.id', '=', 'student_enrollments.group_id')
            ->pluck('groups.name', 'student_enrollments.student_id');

        return $rows->values()->map(fn ($row, int $index) => [
            'rank' => $index + 1,
            'student_id' => (int) $row->student_id,
            'name' => (string) $row->name,
            'student_number' => $row->student_number,
            'group' => $groups[$row->student_id] ?? null,
            'average_percentage' => round((float) $row->average_percentage, 2),
            'tests_taken' => (int) $row->tests_taken,
            'total_score' => round((float) $row->total_score, 2),
        ]);
    }
}
