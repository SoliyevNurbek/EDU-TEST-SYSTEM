<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

class InstitutionSetting extends Model
{
    use BelongsToInstitution;

    protected $fillable = ['institution_id', 'settings'];

    protected function casts(): array
    {
        return ['settings' => 'array'];
    }
}
