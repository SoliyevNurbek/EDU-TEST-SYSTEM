<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveMemberRequest;
use App\Http\Resources\UserResource;
use App\Models\EduTest;
use App\Models\TeacherAssignment;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\MemberService;
use App\Support\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rules\Exists;

class TeacherController extends Controller
{
    public function __construct(private MemberService $members, private AuditLogger $audit) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return UserResource::collection(ListQuery::paginate(
            User::query()
                ->forInstitution((int) $request->user()->institution_id)
                ->role(UserRole::Teacher->value)
                ->with(['roles', 'teacherAssignments.subject', 'teacherAssignments.group']),
            $request,
            searchable: ['name', 'email', 'phone'],
            sortable: ['name', 'created_at', 'last_login_at'],
            filterable: [
                'status' => 'status',
                'subject_id' => fn ($query, $subjectId) => $query->whereHas('teacherAssignments', fn ($assignment) => $assignment->where('subject_id', (int) $subjectId)),
            ],
            defaultSort: 'name',
        ));
    }

    public function store(SaveMemberRequest $request): JsonResponse
    {
        $teacher = $this->members->create((int) $request->user()->institution_id, UserRole::Teacher, $request->validated());

        return (new UserResource($this->load($teacher)))->response()->setStatusCode(201);
    }

    public function show(User $teacher): UserResource
    {
        return new UserResource($this->load($teacher));
    }

    public function update(SaveMemberRequest $request, User $teacher): UserResource
    {
        return new UserResource($this->load($this->members->update($teacher, $request->validated())));
    }

    public function destroy(User $teacher): JsonResponse
    {
        if ($teacher->teacherAssignments()->exists() || EduTest::query()->where('created_by', $teacher->id)->exists()) {
            $teacher->update(['status' => 'disabled']);
            $this->audit->record('teacher.disabled', $teacher);

            return response()->json(['message' => 'The teacher owns assignments or tests, so the account was disabled instead of deleted.']);
        }

        $teacher->delete();
        $this->audit->record('teacher.deleted', $teacher);

        return response()->json(null, 204);
    }

    /**
     * Assign the teacher to a subject, optionally for a single group.
     */
    public function assign(Request $request, User $teacher): JsonResponse
    {
        $institutionId = (int) $request->user()->institution_id;

        $data = $request->validate([
            'subject_id' => ['required', 'integer', (new Exists('subjects', 'id'))->where('institution_id', $institutionId)],
            'group_id' => ['nullable', 'integer', (new Exists('groups', 'id'))->where('institution_id', $institutionId)],
        ]);

        $assignment = TeacherAssignment::query()->firstOrCreate([
            'institution_id' => $institutionId,
            'teacher_id' => $teacher->id,
            'subject_id' => $data['subject_id'],
            'group_id' => $data['group_id'] ?? null,
        ]);

        $this->audit->record('teacher.assigned', $assignment, $data);

        return (new UserResource($this->load($teacher)))->response()->setStatusCode($assignment->wasRecentlyCreated ? 201 : 200);
    }

    public function unassign(User $teacher, TeacherAssignment $assignment): UserResource
    {
        abort_unless($assignment->teacher_id === $teacher->id, 404);

        $assignment->delete();
        $this->audit->record('teacher.unassigned', $assignment);

        return new UserResource($this->load($teacher));
    }

    private function load(User $teacher): User
    {
        return $teacher->load(['roles', 'teacherAssignments.subject', 'teacherAssignments.group']);
    }
}
