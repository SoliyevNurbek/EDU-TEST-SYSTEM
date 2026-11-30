<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Models\AcademicYear;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Unique;

class AcademicYearController extends CatalogController
{
    protected function model(): string
    {
        return AcademicYear::class;
    }

    protected function query(): Builder
    {
        return AcademicYear::query()->withCount('groups');
    }

    protected function sortable(): array
    {
        return ['name', 'starts_at', 'created_at'];
    }

    protected function rules(Request $request, ?Model $record): array
    {
        return [
            'name' => ['required', 'string', 'max:64', (new Unique('academic_years', 'name'))
                ->where('institution_id', $this->tenantId($request))
                ->ignore($record?->getKey())],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'is_current' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Only one academic year can be current per institution.
     */
    protected function afterSave(Model $record, array $data): void
    {
        if ($data['is_current'] ?? false) {
            AcademicYear::query()->whereKeyNot($record->getKey())->update(['is_current' => false]);
        }
    }
}
