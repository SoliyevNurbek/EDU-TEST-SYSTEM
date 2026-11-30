<?php

namespace App\Models;

use App\Enums\TestStatus;
use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class EduTest extends Model
{
    use BelongsToInstitution;
    use HasFactory;
    use SoftDeletes;

    protected $table = 'tests';

    protected $fillable = [
        'institution_id',
        'subject_id',
        'created_by',
        'title',
        'description',
        'type',
        'question_count',
        'duration_minutes',
        'attempt_limit',
        'pass_percentage',
        'starts_at',
        'ends_at',
        'status',
        'published_at',
        'randomize_questions',
        'randomize_options',
        'show_results',
    ];

    protected function casts(): array
    {
        return [
            'status' => TestStatus::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'published_at' => 'datetime',
            'randomize_questions' => 'boolean',
            'randomize_options' => 'boolean',
            'show_results' => 'boolean',
            'question_count' => 'integer',
            'duration_minutes' => 'integer',
            'attempt_limit' => 'integer',
            'pass_percentage' => 'integer',
        ];
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function questions(): BelongsToMany
    {
        return $this->belongsToMany(Question::class, 'test_questions', 'test_id', 'question_id')
            ->withPivot(['position', 'institution_id'])
            ->withTimestamps()
            ->orderByPivot('position');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(TestAssignment::class, 'test_id');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(TestAttempt::class, 'test_id');
    }

    public function results(): HasMany
    {
        return $this->hasMany(Result::class, 'test_id');
    }

    public function isOpenAt(\DateTimeInterface $moment): bool
    {
        if ($this->status !== TestStatus::Published) {
            return false;
        }

        if ($this->starts_at && $moment < $this->starts_at) {
            return false;
        }

        return ! ($this->ends_at && $moment > $this->ends_at);
    }

    /**
     * Published tests assigned to the student directly or to one of their active groups.
     */
    public function scopeAvailableTo(Builder $query, User $student): Builder
    {
        $groupIds = $student->activeGroupIds();

        return $query
            ->where('status', TestStatus::Published->value)
            ->whereHas('assignments', function (Builder $assignment) use ($student, $groupIds) {
                $assignment->where(function (Builder $target) use ($student, $groupIds) {
                    $target->where('student_id', $student->id)
                        ->when($groupIds !== [], fn (Builder $q) => $q->orWhereIn('group_id', $groupIds));
                });
            });
    }

    public function isAssignedTo(User $student): bool
    {
        return static::query()->whereKey($this->id)->availableTo($student)->exists();
    }
}
