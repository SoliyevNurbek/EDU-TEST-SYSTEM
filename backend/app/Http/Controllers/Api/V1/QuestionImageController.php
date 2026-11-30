<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\QuestionResource;
use App\Models\Question;
use App\Models\TestAttempt;
use App\Services\QuestionImageService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Upload, removal and authorized delivery of question images. Images are never
 * public: teachers read them through the question, students only through an
 * attempt they own whose snapshot contains the question.
 */
class QuestionImageController extends Controller
{
    public function __construct(private QuestionImageService $images) {}

    public function store(Request $request, Question $question): QuestionResource
    {
        Gate::authorize('update', $question);

        $request->validate([
            'image' => ['required', 'file', 'image', 'mimes:jpeg,jpg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp', 'max:2048'],
        ]);

        return new QuestionResource($this->images->store($question, $request->file('image'))->load(['subject', 'category', 'options']));
    }

    public function destroy(Question $question): QuestionResource
    {
        Gate::authorize('update', $question);

        return new QuestionResource($this->images->remove($question)->load(['subject', 'category', 'options']));
    }

    public function showForTeacher(Question $question): StreamedResponse
    {
        Gate::authorize('view', $question);
        abort_if($question->image_path === null, 404);

        return $this->stream($question->image_path);
    }

    public function showForStudent(TestAttempt $attempt, int $questionId): StreamedResponse
    {
        Gate::authorize('view', $attempt);

        $item = collect($attempt->question_snapshot)->firstWhere('question_id', $questionId);
        abort_if(! $item || empty($item['image_path']), 404);

        return $this->stream($item['image_path']);
    }

    private function stream(string $path): StreamedResponse
    {
        $disk = Storage::disk(QuestionImageService::DISK);
        abort_unless($disk->exists($path), 404);

        return $disk->response($path, null, [
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline',
        ]);
    }
}
