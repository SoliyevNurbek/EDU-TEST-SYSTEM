<?php

namespace App\Services;

use App\Enums\AttemptStatus;
use App\Enums\TestStatus;
use App\Models\EduTest;
use App\Models\Result;
use App\Models\StudentEnrollment;
use App\Models\TestAttempt;
use App\Models\User;
use App\Notifications\ResultReady;
use App\Notifications\TestPublished;
use App\Notifications\TestReminder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Notification;

/**
 * Who should hear about a test, and the scheduled reminders. Each scheduled
 * reminder is claimed with a conditional update on its marker column, so
 * overlapping scheduler runs cannot send it twice.
 */
class TestNotifier
{
    /**
     * Active students assigned to the test directly or through an active group enrollment.
     *
     * @return Collection<int, User>
     */
    public function assignees(EduTest $test): Collection
    {
        $assignments = $test->assignments()->withoutGlobalScopes()->get(['group_id', 'student_id']);

        return User::query()
            ->forInstitution((int) $test->institution_id)
            ->where('status', 'active')
            ->where(fn ($query) => $query
                ->whereIn('id', $assignments->pluck('student_id')->filter())
                ->orWhereIn('id', StudentEnrollment::query()->withoutGlobalScopes()
                    ->where('institution_id', $test->institution_id)
                    ->whereIn('group_id', $assignments->pluck('group_id')->filter())
                    ->where('status', 'active')
                    ->select('student_id')))
            ->get();
    }

    public function published(EduTest $test): void
    {
        Notification::send($this->assignees($test), new TestPublished($test));
    }

    public function resultReady(Result $result): void
    {
        $result->loadMissing(['test', 'student']);

        if ($result->student) {
            $result->student->notify(new ResultReady($result, (bool) $result->test?->show_results));
        }
    }

    /**
     * Sends due reminders; returns how many tests were notified per kind.
     *
     * @return array{upcoming: int, opened: int, deadline: int}
     */
    public function sendDueReminders(): array
    {
        $now = now();
        $published = fn () => EduTest::query()->withoutGlobalScopes()->where('status', TestStatus::Published->value)->whereNull('deleted_at');

        $counts = ['upcoming' => 0, 'opened' => 0, 'deadline' => 0];

        foreach ($published()->whereNull('upcoming_notified_at')->whereBetween('starts_at', [$now, $now->copy()->addDay()])->get() as $test) {
            $counts['upcoming'] += $this->claimAndSend($test, 'upcoming_notified_at', 'upcoming', $this->assignees($test));
        }

        foreach ($published()->whereNull('opened_notified_at')->whereBetween('starts_at', [$now->copy()->subHour(), $now])->get() as $test) {
            $counts['opened'] += $this->claimAndSend($test, 'opened_notified_at', 'opened', $this->assignees($test));
        }

        foreach ($published()->whereNull('deadline_notified_at')->whereBetween('ends_at', [$now, $now->copy()->addDay()])->get() as $test) {
            $finished = TestAttempt::query()->withoutGlobalScopes()->where('test_id', $test->id)
                ->where('status', '!=', AttemptStatus::InProgress->value)->pluck('student_id')->all();
            $pending = $this->assignees($test)->reject(fn (User $student) => in_array($student->id, $finished, true));
            $counts['deadline'] += $this->claimAndSend($test, 'deadline_notified_at', 'deadline', $pending);
        }

        return $counts;
    }

    /**
     * @param  Collection<int, User>  $students
     */
    private function claimAndSend(EduTest $test, string $marker, string $kind, Collection $students): int
    {
        $claimed = EduTest::query()->withoutGlobalScopes()->whereKey($test->id)->whereNull($marker)->update([$marker => now()]);

        if ($claimed === 0) {
            return 0;
        }

        Notification::send($students, new TestReminder($test, $kind));

        return 1;
    }
}
