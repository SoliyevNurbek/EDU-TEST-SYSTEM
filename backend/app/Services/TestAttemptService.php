<?php

namespace App\Services;

use App\Enums\AttemptStatus;
use App\Enums\QuestionType;
use App\Models\EduTest;
use App\Models\Question;
use App\Models\Result;
use App\Models\StudentResponse;
use App\Models\TestAttempt;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Server-authoritative test engine: the server owns the timer, the question
 * snapshot, the correct answers and the grading. Clients only send answers.
 */
class TestAttemptService
{
    public function __construct(private AuditLogger $audit, private TestNotifier $notifier) {}

    public function start(EduTest $test, User $student, ?string $ipAddress = null, ?string $userAgent = null): TestAttempt
    {
        if ((int) $test->institution_id !== (int) $student->institution_id) {
            abort(404);
        }

        if (! $test->isAssignedTo($student)) {
            abort(403, 'This test is not assigned to you.');
        }

        if (! $test->isOpenAt(now())) {
            throw ValidationException::withMessages(['test' => 'This test is not open right now.']);
        }

        $attempt = DB::transaction(function () use ($test, $student, $ipAddress, $userAgent) {
            // Serializes concurrent starts by the same student (two devices, double tap):
            // the second request waits, then finds and resumes the attempt the first created.
            // This row lock is the only one needed: a locking read on test_attempts would
            // take InnoDB gap locks shared across students and deadlock their inserts.
            User::query()->whereKey($student->id)->lockForUpdate()->first();

            $active = TestAttempt::query()
                ->where('test_id', $test->id)
                ->where('student_id', $student->id)
                ->where('status', AttemptStatus::InProgress->value)
                ->first();

            if ($active && ! $active->hasExpired()) {
                return $active;
            }

            if ($active) {
                $this->grade($active);
            }

            $attemptCount = TestAttempt::query()
                ->where('test_id', $test->id)
                ->where('student_id', $student->id)
                ->count();

            if ($attemptCount >= $test->attempt_limit) {
                throw ValidationException::withMessages(['test' => 'You have used all attempts for this test.']);
            }

            $questions = $this->pickQuestions($test);

            if ($questions->isEmpty()) {
                throw ValidationException::withMessages(['test' => 'This test has no questions yet.']);
            }

            $expiresAt = now()->addMinutes($test->duration_minutes);

            if ($test->ends_at && $test->ends_at->lt($expiresAt)) {
                $expiresAt = $test->ends_at->copy();
            }

            return TestAttempt::create([
                'institution_id' => $test->institution_id,
                'test_id' => $test->id,
                'student_id' => $student->id,
                'question_snapshot' => $this->snapshot($test, $questions),
                'started_at' => now(),
                'expires_at' => $expiresAt,
                'status' => AttemptStatus::InProgress,
                'ip_address' => $ipAddress,
                'user_agent' => $userAgent !== null ? mb_substr($userAgent, 0, 255) : null,
                'last_activity_at' => now(),
            ]);
        }, attempts: 3);

        if ($attempt->wasRecentlyCreated) {
            $this->audit->record('attempt.started', $attempt, ['test_id' => $test->id], $student);
        }

        return $attempt;
    }

    /**
     * Idempotent answer save. Replaying the same idempotency key returns the stored
     * response unchanged; saving the same question again overwrites the answer.
     *
     * @param  list<int>  $optionIds
     */
    public function autosave(TestAttempt $attempt, int $questionId, array $optionIds, ?string $idempotencyKey): StudentResponse
    {
        if ($idempotencyKey !== null) {
            $replayed = $attempt->responses()->where('idempotency_key', $idempotencyKey)->first();

            if ($replayed) {
                return $replayed;
            }
        }

        if (! $attempt->isInProgress()) {
            throw ValidationException::withMessages(['attempt' => 'This attempt has already been submitted.']);
        }

        if ($attempt->hasExpired()) {
            $this->submit($attempt);

            throw ValidationException::withMessages(['attempt' => 'Time is over. Your answers were submitted automatically.']);
        }

        $question = collect($attempt->question_snapshot)->firstWhere('question_id', $questionId);

        if ($question === null) {
            throw ValidationException::withMessages(['question_id' => 'This question is not part of the attempt.']);
        }

        $optionIds = array_values(array_unique(array_map('intval', $optionIds)));
        $allowedOptionIds = collect($question['options'])->pluck('id')->map(fn ($id) => (int) $id)->all();

        if (array_diff($optionIds, $allowedOptionIds) !== []) {
            throw ValidationException::withMessages(['selected_option_ids' => 'One or more options do not belong to this question.']);
        }

        $type = QuestionType::tryFrom((string) $question['type']) ?? QuestionType::SingleChoice;

        if (! $type->allowsMultipleAnswers() && count($optionIds) > 1) {
            throw ValidationException::withMessages(['selected_option_ids' => 'Only one option can be selected for this question.']);
        }

        try {
            $response = StudentResponse::updateOrCreate(
                ['attempt_id' => $attempt->id, 'question_id' => $questionId],
                [
                    'institution_id' => $attempt->institution_id,
                    'selected_option_ids' => $optionIds,
                    'idempotency_key' => $idempotencyKey,
                    'answered_at' => now(),
                ],
            );
        } catch (UniqueConstraintViolationException) {
            // A concurrent request with the same key or question won the race; return its row.
            $response = $attempt->responses()
                ->when(
                    $idempotencyKey !== null,
                    fn ($query) => $query->where('idempotency_key', $idempotencyKey),
                    fn ($query) => $query->where('question_id', $questionId),
                )
                ->firstOrFail();
        }

        $attempt->forceFill(['last_activity_at' => now()])->save();

        return $response;
    }

    /**
     * Grade and close the attempt. Safe to call repeatedly: a second call returns the stored result.
     */
    public function submit(TestAttempt $attempt): Result
    {
        $result = DB::transaction(function () use ($attempt) {
            $locked = TestAttempt::query()->whereKey($attempt->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isInProgress()) {
                return $locked->result()->firstOrFail();
            }

            return $this->grade($locked);
        });

        $attempt->refresh();

        if ($result->wasRecentlyCreated) {
            $this->notifier->resultReady($result);
        }

        return $result;
    }

    /**
     * Auto-submit every attempt whose server-side timer has run out.
     */
    public function finalizeExpired(): int
    {
        $count = 0;

        TestAttempt::query()
            ->withoutGlobalScopes()
            ->where('status', AttemptStatus::InProgress->value)
            ->where('expires_at', '<=', now())
            ->chunkById(100, function ($attempts) use (&$count) {
                foreach ($attempts as $attempt) {
                    $this->submit($attempt);
                    $count++;
                }
            });

        return $count;
    }

    /**
     * Per-question outcome for a graded attempt. Correct option IDs are never included.
     *
     * @return list<array{question_id: int, prompt: string, answered: bool, is_correct: bool, points: int}>
     */
    public function breakdown(TestAttempt $attempt): array
    {
        $responses = $attempt->responses()->get()->keyBy('question_id');

        return collect($attempt->question_snapshot)->map(function (array $item) use ($responses) {
            $selected = $responses->get($item['question_id'])?->selected_option_ids ?? [];

            return [
                'question_id' => (int) $item['question_id'],
                'prompt' => (string) $item['prompt'],
                'answered' => $selected !== [],
                'is_correct' => $this->isCorrect($selected, $item['correct_option_ids']),
                'points' => (int) ($item['points'] ?? 1),
            ];
        })->values()->all();
    }

    private function grade(TestAttempt $attempt): Result
    {
        $responses = $attempt->responses()->get()->keyBy('question_id');
        $snapshot = collect($attempt->question_snapshot);
        $correct = 0;
        $incorrect = 0;
        $unanswered = 0;
        $score = 0;
        $maxScore = 0;

        foreach ($snapshot as $item) {
            $points = (int) ($item['points'] ?? 1);
            $maxScore += $points;
            $selected = $responses->get($item['question_id'])?->selected_option_ids ?? [];

            if ($selected === []) {
                $unanswered++;
            } elseif ($this->isCorrect($selected, $item['correct_option_ids'])) {
                $correct++;
                $score += $points;
            } else {
                $incorrect++;
            }
        }

        $finishedAt = now()->min($attempt->expires_at);
        $isLate = now()->greaterThan($attempt->expires_at);

        $attempt->update([
            'status' => $isLate ? AttemptStatus::Expired : AttemptStatus::Submitted,
            'submitted_at' => now(),
        ]);

        $durationLimit = (int) $attempt->started_at->diffInSeconds($attempt->expires_at);

        return Result::create([
            'institution_id' => $attempt->institution_id,
            'attempt_id' => $attempt->id,
            'test_id' => $attempt->test_id,
            'student_id' => $attempt->student_id,
            'score' => $score,
            'percentage' => $maxScore > 0 ? round($score / $maxScore * 100, 2) : 0,
            'correct_answers' => $correct,
            'incorrect_answers' => $incorrect,
            'unanswered_answers' => $unanswered,
            'elapsed_seconds' => min(max(0, (int) $attempt->started_at->diffInSeconds($finishedAt)), $durationLimit),
        ]);
    }

    /**
     * @param  array<int, mixed>  $selected
     * @param  array<int, mixed>  $expected
     */
    private function isCorrect(array $selected, array $expected): bool
    {
        $normalize = fn (array $ids) => collect($ids)->map(fn ($id) => (int) $id)->unique()->sort()->values()->all();

        return $selected !== [] && $normalize($selected) === $normalize($expected);
    }

    /**
     * Questions chosen in the test builder, or a random pool from the subject when none were chosen.
     *
     * @return Collection<int, Question>
     */
    private function pickQuestions(EduTest $test): Collection
    {
        $questions = $test->questions()->with('options')->get();

        if ($questions->isEmpty()) {
            $questions = Question::query()
                ->with('options')
                ->where('institution_id', $test->institution_id)
                ->where('subject_id', $test->subject_id)
                ->inRandomOrder()
                ->limit($test->question_count)
                ->get();
        }

        return $test->randomize_questions ? $questions->shuffle() : $questions;
    }

    /**
     * @param  Collection<int, Question>  $questions
     * @return list<array<string, mixed>>
     */
    private function snapshot(EduTest $test, Collection $questions): array
    {
        return $questions->map(function (Question $question) use ($test) {
            $options = $question->options->sortBy('position')->values();

            if ($test->randomize_options) {
                $options = $options->shuffle();
            }

            return [
                'question_id' => $question->id,
                'prompt' => $question->prompt,
                'type' => $question->type->value,
                'points' => $question->points ?? 1,
                'image_path' => $question->image_path,
                'options' => $options->map(fn ($option) => [
                    'id' => $option->id,
                    'text' => $option->text,
                ])->values()->all(),
                'correct_option_ids' => $question->options->where('is_correct', true)->pluck('id')->values()->all(),
            ];
        })->values()->all();
    }
}
