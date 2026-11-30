<?php

namespace App\Http\Controllers\Api\V1\Student;

use App\Http\Controllers\Controller;
use App\Http\Resources\AttemptResource;
use App\Http\Resources\ResultResource;
use App\Models\EduTest;
use App\Models\TestAttempt;
use App\Services\TestAttemptService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Test-taking flow. The server owns the timer, the snapshot and grading;
 * the client only sends selected option IDs and never receives correct answers.
 */
class AttemptController extends Controller
{
    public function __construct(private TestAttemptService $engine) {}

    /**
     * Start a new attempt, or resume the one already in progress.
     */
    public function store(Request $request, EduTest $test): JsonResponse
    {
        $attempt = $this->engine->start($test, $request->user(), $request->ip(), $request->userAgent());

        return (new AttemptResource($attempt->load('test')))
            ->withQuestions()
            ->response()
            ->setStatusCode($attempt->wasRecentlyCreated ? 201 : 200);
    }

    /**
     * Resume after a reload or lost connection: returns questions, saved answers and remaining time.
     */
    public function show(TestAttempt $attempt): AttemptResource
    {
        Gate::authorize('view', $attempt);

        if ($attempt->isInProgress() && $attempt->hasExpired()) {
            $this->engine->submit($attempt);
            $attempt->refresh();
        }

        return (new AttemptResource($attempt->load('test')))->withQuestions();
    }

    /**
     * Idempotent autosave of one answer. Clients send an Idempotency-Key header
     * (or idempotency_key field) so retries after a network failure are harmless.
     */
    public function answer(Request $request, TestAttempt $attempt): JsonResponse
    {
        Gate::authorize('update', $attempt);

        $data = $request->validate([
            'question_id' => ['required', 'integer'],
            'selected_option_ids' => ['present', 'array', 'max:10'],
            'selected_option_ids.*' => ['integer'],
            'idempotency_key' => ['nullable', 'string', 'max:128'],
        ]);

        $key = $request->header('Idempotency-Key') ?: ($data['idempotency_key'] ?? null);

        $response = $this->engine->autosave($attempt, (int) $data['question_id'], $data['selected_option_ids'], $key);

        return response()->json(['data' => [
            'question_id' => (int) $response->question_id,
            'selected_option_ids' => $response->selected_option_ids ?? [],
            'saved_at' => $response->answered_at?->toIso8601String(),
            'remaining_seconds' => $attempt->refresh()->remainingSeconds(),
        ]]);
    }

    /**
     * Submit and grade. Repeated submissions return the stored result.
     */
    public function submit(TestAttempt $attempt): JsonResponse
    {
        Gate::authorize('update', $attempt);

        $result = $this->engine->submit($attempt);
        $test = $attempt->test()->withTrashed()->first();

        return response()->json([
            'data' => new ResultResource($result->load('test')),
            'show_results' => (bool) $test?->show_results,
        ]);
    }
}
