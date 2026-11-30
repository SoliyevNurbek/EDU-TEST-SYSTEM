<?php

namespace App\Services;

use App\Enums\PlanFeature;
use App\Models\Question;
use App\Models\TestAttempt;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Question images on the private disk. Uploads are decoded and re-encoded with
 * GD, which drops EXIF metadata and anything that is not pixel data, and are
 * stored under a random name per institution. Files referenced by an attempt
 * snapshot are kept when the question image is replaced or removed, so past
 * attempts keep showing what the student saw.
 */
class QuestionImageService
{
    public const DISK = 'local';

    public const MAX_DIMENSION = 4000;

    public function __construct(private PlanLimits $limits, private AuditLogger $audit) {}

    public function store(Question $question, UploadedFile $file): Question
    {
        $institutionId = (int) $question->institution_id;
        $this->limits->ensureFeature($institutionId, PlanFeature::QuestionImages);

        [$binary, $extension] = $this->reencode($file);

        return DB::transaction(function () use ($question, $binary, $extension, $institutionId) {
            $this->limits->ensureStorage($institutionId, strlen($binary) - (int) $question->image_size);

            $path = "question-images/{$institutionId}/".Str::uuid().'.'.$extension;
            Storage::disk(self::DISK)->put($path, $binary);

            $previous = $question->image_path;
            $question->update(['image_path' => $path, 'image_size' => strlen($binary)]);
            $this->discardIfUnreferenced($previous);
            $this->audit->record('question.image_uploaded', $question, ['bytes' => strlen($binary)]);

            return $question;
        });
    }

    public function remove(Question $question): Question
    {
        $previous = $question->image_path;
        $question->update(['image_path' => null, 'image_size' => null]);
        $this->discardIfUnreferenced($previous);
        $this->audit->record('question.image_removed', $question);

        return $question;
    }

    /**
     * @return array{0: string, 1: string} binary and extension
     */
    private function reencode(UploadedFile $file): array
    {
        $info = @getimagesize($file->getRealPath());
        $image = $info ? @imagecreatefromstring((string) file_get_contents($file->getRealPath())) : false;

        if (! $info || $image === false) {
            throw ValidationException::withMessages(['image' => 'The file is not a valid image.']);
        }

        if ($info[0] > self::MAX_DIMENSION || $info[1] > self::MAX_DIMENSION) {
            imagedestroy($image);
            throw ValidationException::withMessages(['image' => 'The image may be at most '.self::MAX_DIMENSION.' pixels wide and high.']);
        }

        $type = $info[2];
        ob_start();

        if ($type === IMAGETYPE_PNG) {
            imagesavealpha($image, true);
            imagepng($image, null, 6);
            $extension = 'png';
        } elseif ($type === IMAGETYPE_WEBP) {
            imagesavealpha($image, true);
            imagewebp($image, null, 85);
            $extension = 'webp';
        } else {
            imagejpeg($image, null, 85);
            $extension = 'jpg';
        }

        $binary = (string) ob_get_clean();
        imagedestroy($image);

        return [$binary, $extension];
    }

    private function discardIfUnreferenced(?string $path): void
    {
        if ($path === null) {
            return;
        }

        $referenced = TestAttempt::query()->withoutGlobalScopes()
            ->where('question_snapshot', 'like', '%'.basename($path).'%')
            ->exists();

        if (! $referenced) {
            Storage::disk(self::DISK)->delete($path);
        }
    }
}
