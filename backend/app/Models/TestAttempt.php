<?php

namespace App\Models;

use App\Enums\AttemptStatus;
use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class TestAttempt extends Model
{
    use BelongsToInstitution;

    protected $fillable = [
        'institution_id',
        'test_id',
        'student_id',
        'question_snapshot',
        'started_at',
        'expires_at',
        'submitted_at',
        'status',
        'ip_address',
        'user_agent',
        'last_activity_at',
    ];

    protected $hidden = ['question_snapshot'];

    protected function casts(): array
    {
        return [
            'status' => AttemptStatus::class,
            'question_snapshot' => 'array',
            'started_at' => 'datetime',
            'expires_at' => 'datetime',
            'submitted_at' => 'datetime',
            'last_activity_at' => 'datetime',
        ];
    }

    public function test(): BelongsTo
    {
        return $this->belongsTo(EduTest::class, 'test_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function responses(): HasMany
    {
        return $this->hasMany(StudentResponse::class, 'attempt_id');
    }

    public function result(): HasOne
    {
        return $this->hasOne(Result::class, 'attempt_id');
    }

    public function isInProgress(): bool
    {
        return $this->status === AttemptStatus::InProgress;
    }

    public function hasExpired(): bool
    {
        return now()->greaterThanOrEqualTo($this->expires_at);
    }

    public function remainingSeconds(): int
    {
        if (! $this->isInProgress()) {
            return 0;
        }

        return max(0, (int) now()->diffInSeconds($this->expires_at, false));
    }

    /**
     * The snapshot with grading data removed, safe to send to the student.
     *
     * @return list<array<string, mixed>>
     */
    public function publicQuestions(): array
    {
        return collect($this->question_snapshot)
            ->map(fn (array $item) => [
                ...collect($item)->except(['correct_option_ids', 'image_path'])->all(),
                'image_url' => empty($item['image_path']) ? null : route('student.attempts.question-image', [$this->id, $item['question_id']]),
            ])
            ->values()
            ->all();
    }
}
