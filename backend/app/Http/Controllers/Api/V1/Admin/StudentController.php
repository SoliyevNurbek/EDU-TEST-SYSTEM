<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\PlanFeature;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveMemberRequest;
use App\Http\Resources\ResultResource;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\MemberService;
use App\Services\PlanLimits;
use App\Support\ListQuery;
use App\Support\Spreadsheet\Xlsx;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StudentController extends Controller
{
    public function __construct(private MemberService $members, private AuditLogger $audit) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return UserResource::collection(ListQuery::paginate(
            $this->baseQuery($request),
            $request,
            searchable: ['name', 'email', 'student_number', 'phone'],
            sortable: ['name', 'student_number', 'created_at', 'last_login_at'],
            filterable: [
                'status' => 'status',
                'group_id' => fn ($query, $groupId) => $query->whereHas('enrollments', fn ($enrollment) => $enrollment
                    ->where('group_id', (int) $groupId)
                    ->where('status', 'active')),
            ],
            defaultSort: 'name',
        ));
    }

    public function store(SaveMemberRequest $request): JsonResponse
    {
        $student = $this->members->create((int) $request->user()->institution_id, UserRole::Student, $request->validated());

        return (new UserResource($this->load($student)))->response()->setStatusCode(201);
    }

    public function show(User $student): JsonResponse
    {
        $results = $student->results()->with('test')->latest()->limit(20)->get();

        return response()->json([
            'data' => new UserResource($this->load($student)),
            'results' => ResultResource::collection($results),
            'summary' => [
                'tests_taken' => $student->results()->count(),
                'average_percentage' => round((float) $student->results()->avg('percentage'), 2),
            ],
        ]);
    }

    public function update(SaveMemberRequest $request, User $student): UserResource
    {
        return new UserResource($this->load($this->members->update($student, $request->validated())));
    }

    /**
     * Students with test history are disabled rather than deleted, so results are never lost.
     */
    public function destroy(User $student): JsonResponse
    {
        if ($student->attempts()->exists()) {
            $student->update(['status' => 'disabled']);
            $this->audit->record('student.disabled', $student);

            return response()->json(['message' => 'The student has test history, so the account was disabled instead of deleted.']);
        }

        $student->delete();
        $this->audit->record('student.deleted', $student);

        return response()->json(null, 204);
    }

    public function export(Request $request, PlanLimits $limits): StreamedResponse
    {
        $limits->ensureFeature((int) $request->user()->institution_id, PlanFeature::ExcelImport);

        $rows = $this->baseQuery($request)->orderBy('name')->lazy()->map(fn (User $student) => [
            $student->name,
            $student->email,
            $student->student_number,
            $student->phone,
            $student->enrollments->firstWhere('status', 'active')?->group?->name,
            $student->status,
        ]);

        return Xlsx::download('students.xlsx', 'Students', ['Name', 'Email', 'Student number', 'Phone', 'Group', 'Status'], $rows);
    }

    private function baseQuery(Request $request): Builder
    {
        return User::query()
            ->forInstitution((int) $request->user()->institution_id)
            ->role(UserRole::Student->value)
            ->with(['roles', 'enrollments' => fn ($query) => $query->where('status', 'active')->with('group')]);
    }

    private function load(User $student): User
    {
        return $student->load(['roles', 'enrollments' => fn ($query) => $query->where('status', 'active')->with('group')]);
    }
}
