<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\CatalogResource;
use App\Services\AuditLogger;
use App\Services\PlanLimits;
use App\Support\ListQuery;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\Unique;

/**
 * Shared CRUD for tenant-owned academic catalog entities. Each subclass names
 * its model, list options and validation rules; the BelongsToInstitution global
 * scope keeps every query and route binding inside the admin's institution.
 */
abstract class CatalogController extends Controller
{
    public function __construct(protected AuditLogger $audit) {}

    /**
     * @return class-string<Model>
     */
    abstract protected function model(): string;

    /**
     * @return array<string, mixed>
     */
    abstract protected function rules(Request $request, ?Model $record): array;

    /**
     * @return list<string>
     */
    protected function searchable(): array
    {
        return ['name'];
    }

    /**
     * @return list<string>
     */
    protected function sortable(): array
    {
        return ['name', 'created_at'];
    }

    /**
     * @return array<string, string|Closure>
     */
    protected function filterable(): array
    {
        return [];
    }

    protected function query(): Builder
    {
        return $this->model()::query();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function afterSave(Model $record, array $data): void {}

    /**
     * Plan-limited resource created by this controller (see PlanLimits), if any.
     */
    protected function limitedResource(): ?string
    {
        return null;
    }

    protected function entityName(): string
    {
        return str(class_basename($this->model()))->snake()->toString();
    }

    protected function resolve(int|string $id): Model
    {
        return $this->query()->findOrFail($id);
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $query = $this->query();

        if ($request->boolean('all')) {
            return CatalogResource::collection(ListQuery::apply($query, $request, $this->searchable(), $this->sortable(), $this->filterable(), 'name')->limit(500)->get());
        }

        return CatalogResource::collection(ListQuery::paginate(
            $query,
            $request,
            $this->searchable(),
            $this->sortable(),
            $this->filterable(),
            'name',
        ));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate($this->rules($request, null));

        $record = DB::transaction(function () use ($request, $data) {
            if ($this->limitedResource() !== null) {
                app(PlanLimits::class)->ensureCanAdd($this->tenantId($request), $this->limitedResource());
            }

            $record = $this->model()::create($data);
            $this->afterSave($record, $data);

            return $record;
        });

        $this->audit->record($this->entityName().'.created', $record);

        return (new CatalogResource($this->resolve($record->getKey())))->response()->setStatusCode(201);
    }

    public function show(int $id): CatalogResource
    {
        return new CatalogResource($this->resolve($id));
    }

    public function update(Request $request, int $id): CatalogResource
    {
        $record = $this->resolve($id);
        $data = $request->validate($this->rules($request, $record));
        $record->update($data);
        $this->afterSave($record, $data);
        $this->audit->record($this->entityName().'.updated', $record, $record->getChanges());

        return new CatalogResource($this->resolve($id));
    }

    public function destroy(int $id): JsonResponse
    {
        $record = $this->resolve($id);
        $record->delete();
        $this->audit->record($this->entityName().'.deleted', $record);

        return response()->json(null, 204);
    }

    protected function tenantId(Request $request): int
    {
        return (int) $request->user()->institution_id;
    }

    protected function tenantUnique(Request $request, string $table, string $column, ?Model $ignore): Unique
    {
        return (new Unique($table, $column))
            ->where('institution_id', $this->tenantId($request))
            ->whereNull('deleted_at')
            ->ignore($ignore?->getKey());
    }

    protected function tenantExists(Request $request, string $table): Exists
    {
        return (new Exists($table, 'id'))->where('institution_id', $this->tenantId($request));
    }
}
