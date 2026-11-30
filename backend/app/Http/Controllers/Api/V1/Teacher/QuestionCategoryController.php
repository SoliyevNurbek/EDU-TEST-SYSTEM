<?php

namespace App\Http\Controllers\Api\V1\Teacher;

use App\Http\Controllers\Controller;
use App\Http\Resources\CatalogResource;
use App\Models\QuestionCategory;
use App\Services\AuditLogger;
use App\Support\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class QuestionCategoryController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $query = QuestionCategory::query()
            ->with('subject')
            ->withCount('questions')
            ->whereIn('subject_id', $request->user()->taughtSubjectIds());

        if ($request->boolean('all')) {
            return CatalogResource::collection(ListQuery::apply($query, $request, ['name'], ['name'], ['subject_id' => 'subject_id'], 'name')->get());
        }

        return CatalogResource::collection(ListQuery::paginate($query, $request, ['name'], ['name', 'created_at'], ['subject_id' => 'subject_id'], 'name'));
    }

    public function store(Request $request): JsonResponse
    {
        $category = QuestionCategory::create($this->validated($request));
        $this->audit->record('question_category.created', $category);

        return (new CatalogResource($category->load('subject')))->response()->setStatusCode(201);
    }

    public function update(Request $request, QuestionCategory $questionCategory): CatalogResource
    {
        $this->ensureTeaches($request, $questionCategory);
        $questionCategory->update($this->validated($request));

        return new CatalogResource($questionCategory->load('subject'));
    }

    public function destroy(Request $request, QuestionCategory $questionCategory): JsonResponse
    {
        $this->ensureTeaches($request, $questionCategory);
        $questionCategory->questions()->update(['category_id' => null]);
        $questionCategory->delete();
        $this->audit->record('question_category.deleted', $questionCategory);

        return response()->json(null, 204);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'subject_id' => ['required', 'integer', Rule::in($request->user()->taughtSubjectIds())],
            'name' => ['required', 'string', 'max:255'],
        ], ['subject_id.in' => 'You are not assigned to this subject.']);
    }

    private function ensureTeaches(Request $request, QuestionCategory $category): void
    {
        abort_unless($request->user()->teachesSubject((int) $category->subject_id), 403, 'You are not assigned to this subject.');
    }
}
