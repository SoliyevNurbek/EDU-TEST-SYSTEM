<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Models\Direction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class DirectionController extends CatalogController
{
    protected function model(): string
    {
        return Direction::class;
    }

    protected function query(): Builder
    {
        return Direction::query()->with('subjects')->withCount(['groups', 'subjects']);
    }

    protected function searchable(): array
    {
        return ['name', 'code'];
    }

    protected function sortable(): array
    {
        return ['name', 'code', 'created_at'];
    }

    protected function rules(Request $request, ?Model $record): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:32', $this->tenantUnique($request, 'directions', 'code', $record)],
            'subject_ids' => ['sometimes', 'array'],
            'subject_ids.*' => ['integer', $this->tenantExists($request, 'subjects')],
        ];
    }

    protected function afterSave(Model $record, array $data): void
    {
        if (array_key_exists('subject_ids', $data)) {
            /** @var Direction $record */
            $record->subjects()->syncWithPivotValues($data['subject_ids'], ['institution_id' => $record->institution_id]);
        }
    }
}
