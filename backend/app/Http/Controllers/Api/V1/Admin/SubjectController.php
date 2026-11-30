<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Models\Subject;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class SubjectController extends CatalogController
{
    protected function model(): string
    {
        return Subject::class;
    }

    protected function query(): Builder
    {
        return Subject::query()->withCount('questions');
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
            'code' => ['required', 'string', 'max:32', $this->tenantUnique($request, 'subjects', 'code', $record)],
        ];
    }
}
