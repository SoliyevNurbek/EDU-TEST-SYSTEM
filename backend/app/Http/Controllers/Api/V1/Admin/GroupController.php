<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Models\Group;
use App\Services\PlanLimits;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Unique;

class GroupController extends CatalogController
{
    protected function model(): string
    {
        return Group::class;
    }

    protected function query(): Builder
    {
        return Group::query()
            ->with(['direction', 'academicYear'])
            ->withCount(['enrollments' => fn (Builder $query) => $query->where('status', 'active')]);
    }

    protected function limitedResource(): ?string
    {
        return PlanLimits::GROUPS;
    }

    protected function filterable(): array
    {
        return [
            'direction_id' => 'direction_id',
            'academic_year_id' => 'academic_year_id',
        ];
    }

    protected function rules(Request $request, ?Model $record): array
    {
        return [
            'name' => ['required', 'string', 'max:255', (new Unique('groups', 'name'))
                ->where('institution_id', $this->tenantId($request))
                ->where('academic_year_id', $request->integer('academic_year_id'))
                ->where('direction_id', $request->integer('direction_id'))
                ->whereNull('deleted_at')
                ->ignore($record?->getKey())],
            'direction_id' => ['required', 'integer', $this->tenantExists($request, 'directions')],
            'academic_year_id' => ['required', 'integer', $this->tenantExists($request, 'academic_years')],
        ];
    }

    public function destroy(int $id): JsonResponse
    {
        $group = $this->resolve($id);

        if ($group->enrollments()->where('status', 'active')->exists()) {
            return response()->json(['message' => 'Move or remove the students of this group first.'], 409);
        }

        return parent::destroy($id);
    }
}
