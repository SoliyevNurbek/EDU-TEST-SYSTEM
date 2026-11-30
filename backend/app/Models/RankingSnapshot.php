<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RankingSnapshot extends Model
{
    use BelongsToInstitution;

    protected $fillable = ['institution_id', 'student_id', 'group_id', 'period', 'period_start', 'score', 'rank'];

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'score' => 'float',
            'rank' => 'integer',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }
}
