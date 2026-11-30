<?php

namespace App\Http\Controllers\Api\V1\Teacher;

use App\Http\Controllers\Controller;
use App\Http\Requests\Teacher\SaveQuestionRequest;
use App\Http\Resources\QuestionResource;
use App\Models\Question;
use App\Services\AuditLogger;
use App\Support\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Question bank. Editing a question never changes attempts already taken,
 * because attempts grade against their own question snapshot.
 */
class QuestionController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return QuestionResource::collection(ListQuery::paginate(
            Question::query()
                ->with(['subject', 'category', 'options'])
                ->whereIn('subject_id', $request->user()->taughtSubjectIds()),
            $request,
            searchable: ['prompt'],
            sortable: ['created_at', 'difficulty', 'points'],
            filterable: [
                'subject_id' => 'subject_id',
                'category_id' => 'category_id',
                'type' => 'type',
                'difficulty' => 'difficulty',
            ],
        ));
    }

    public function store(SaveQuestionRequest $request): JsonResponse
    {
        $question = DB::transaction(function () use ($request) {
            $question = Question::create([
                ...collect($request->validated())->except('options')->all(),
                'created_by' => $request->user()->id,
            ]);
            $this->syncOptions($question, $request->validated('options'));

            return $question;
        });

        $this->audit->record('question.created', $question);

        return (new QuestionResource($question->load(['subject', 'category', 'options'])))->response()->setStatusCode(201);
    }

    public function show(Question $question): QuestionResource
    {
        Gate::authorize('view', $question);

        return new QuestionResource($question->load(['subject', 'category', 'options', 'author']));
    }

    public function update(SaveQuestionRequest $request, Question $question): QuestionResource
    {
        Gate::authorize('update', $question);

        DB::transaction(function () use ($request, $question) {
            $question->update(collect($request->validated())->except('options')->all());
            $this->syncOptions($question, $request->validated('options'));
        });

        $this->audit->record('question.updated', $question);

        return new QuestionResource($question->load(['subject', 'category', 'options']));
    }

    public function destroy(Question $question): JsonResponse
    {
        Gate::authorize('delete', $question);

        $question->delete();
        $this->audit->record('question.deleted', $question);

        return response()->json(null, 204);
    }

    /**
     * Options are replaced as a whole; positions follow the submitted order.
     *
     * @param  list<array{text: string, is_correct: bool}>  $options
     */
    private function syncOptions(Question $question, array $options): void
    {
        $question->options()->delete();

        foreach (array_values($options) as $index => $option) {
            $question->options()->create([
                'institution_id' => $question->institution_id,
                'text' => $option['text'],
                'is_correct' => (bool) $option['is_correct'],
                'position' => $index + 1,
            ]);
        }
    }
}
