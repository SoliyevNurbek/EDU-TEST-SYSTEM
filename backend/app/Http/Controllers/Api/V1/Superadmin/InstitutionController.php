<?php

namespace App\Http\Controllers\Api\V1\Superadmin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Resources\InstitutionResource;
use App\Models\Institution;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\PlanLimits;
use App\Support\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class InstitutionController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Institution::query()->withCount('users')->with('activeSubscription.plan');

        return InstitutionResource::collection(ListQuery::paginate(
            $query,
            $request,
            searchable: ['name', 'code', 'email'],
            sortable: ['name', 'code', 'created_at', 'status'],
            filterable: ['status' => 'status'],
        ));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            ...$this->rules(),
            'admin.name' => ['required', 'string', 'max:255'],
            'admin.email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'admin.password' => ['required', Password::defaults()],
        ]);

        $institution = DB::transaction(function () use ($data) {
            $institution = Institution::create(collect($data)->except('admin')->all());
            $institution->settings()->create(['settings' => []]);

            $admin = User::create([
                'name' => $data['admin']['name'],
                'email' => $data['admin']['email'],
                'password' => $data['admin']['password'],
                'institution_id' => $institution->id,
                'status' => 'active',
            ]);
            $admin->assignRole(UserRole::Admin->value);

            return $institution;
        });

        $this->audit->record('institution.created', $institution, ['code' => $institution->code], institutionId: $institution->id);

        return (new InstitutionResource($institution->loadCount('users')))->response()->setStatusCode(201);
    }

    public function show(Institution $institution, PlanLimits $limits): JsonResponse
    {
        return response()->json([
            'data' => new InstitutionResource($institution->loadCount('users')->load(['domains', 'activeSubscription.plan'])),
            'usage' => $limits->summary($institution->id),
        ]);
    }

    public function update(Request $request, Institution $institution): InstitutionResource
    {
        $institution->update($request->validate($this->rules($institution)));
        $this->audit->record('institution.updated', $institution, $institution->getChanges(), institutionId: $institution->id);

        return new InstitutionResource($institution->loadCount('users'));
    }

    public function destroy(Institution $institution): JsonResponse
    {
        $institution->update(['status' => 'suspended']);
        $institution->delete();
        $this->audit->record('institution.deleted', $institution, institutionId: $institution->id);

        return response()->json(null, 204);
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(?Institution $institution = null): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:32', 'alpha_dash', Rule::unique('institutions', 'code')->ignore($institution)],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32'],
            'address' => ['nullable', 'string', 'max:255'],
            'timezone' => ['sometimes', 'timezone'],
            'locale' => ['sometimes', Rule::in(['uz', 'ru', 'en'])],
            'status' => ['sometimes', Rule::in(['active', 'suspended'])],
        ];
    }
}
