<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Result extends Model
{
    use BelongsToInstitution;

    protected $fillable = [
        'institution_id',
        'attempt_id',
        'test_id',
        'student_id',
        'score',
        'percentage',
        'correct_answers',
        'incorrect_answers',
        'unanswered_answers',
        'elapsed_seconds',
    ];

    protected function casts(): array
    {
        return [
            'score' => 'float',
            'percentage' => 'float',
            'correct_answers' => 'integer',
            'incorrect_answers' => 'integer',
            'unanswered_answers' => 'integer',
            'elapsed_seconds' => 'integer',
        ];
    }

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(TestAttempt::class, 'attempt_id');
    }

    public function test(): BelongsTo
    {
        return $this->belongsTo(EduTest::class, 'test_id')->withTrashed();
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }
}
