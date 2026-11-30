<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One spreadsheet import run (synchronous or queued) and its row-level report.
 */
class DataImport extends Model
{
    use BelongsToInstitution;

    protected $fillable = [
        'institution_id', 'user_id', 'type', 'status', 'original_name', 'file_path',
        'options', 'total_rows', 'created_rows', 'errors', 'finished_at',
    ];

    protected $hidden = ['file_path'];

    protected function casts(): array
    {
        return [
            'options' => 'array',
            'errors' => 'array',
            'finished_at' => 'datetime',
            'total_rows' => 'integer',
            'created_rows' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function report(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'status' => $this->status,
            'file' => $this->original_name,
            'total' => $this->total_rows,
            'created' => $this->created_rows,
            'failed' => count($this->errors ?? []),
            'errors' => array_slice($this->errors ?? [], 0, 500),
            'finished_at' => $this->finished_at?->toIso8601String(),
        ];
    }
}
