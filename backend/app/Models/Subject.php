<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Subject extends Model
{
    use BelongsToInstitution;
    use HasFactory;
    use SoftDeletes;

    protected $fillable = ['institution_id', 'name', 'code'];

    public function questions(): HasMany
    {
        return $this->hasMany(Question::class);
    }

    public function directions(): BelongsToMany
    {
        return $this->belongsToMany(Direction::class)->withPivot('institution_id')->withTimestamps();
    }

    public function tests(): HasMany
    {
        return $this->hasMany(EduTest::class);
    }
}
