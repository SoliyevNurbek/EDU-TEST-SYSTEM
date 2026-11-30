<?php

namespace App\Http\Controllers\Api\V1\Superadmin;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\ListQuery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * Platform-wide user directory (all institutions).
 */
class UserController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return UserResource::collection(ListQuery::paginate(
            User::query()->with(['institution', 'roles']),
            $request,
            searchable: ['name', 'email', 'student_number'],
            sortable: ['name', 'email', 'created_at', 'last_login_at'],
            filterable: [
                'institution_id' => 'institution_id',
                'status' => 'status',
                'role' => fn ($query, $role) => $query->role((string) $role),
            ],
        ));
    }

    public function update(Request $request, User $user): UserResource
    {
        abort_if($user->is($request->user()), 422, 'You cannot change your own account here.');

        $user->update($request->validate([
            'status' => ['required', Rule::in(['active', 'disabled'])],
        ]));

        $this->audit->record('user.status_changed', $user, ['status' => $user->status], institutionId: $user->institution_id);

        return new UserResource($user->load(['institution', 'roles']));
    }
}
