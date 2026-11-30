<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\StudentEnrollment;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\MemberService;
use App\Support\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Exists;

class EnrollmentController extends Controller
{
    public function __construct(private MemberService $members, private AuditLogger $audit) {}

    public function index(Request $request): JsonResponse
    {
        $page = ListQuery::paginate(
            StudentEnrollment::query()->with(['student:id,name,student_number', 'group:id,name', 'academicYear:id,name']),
            $request,
            sortable: ['created_at'],
            filterable: [
                'group_id' => 'group_id',
                'academic_year_id' => 'academic_year_id',
                'status' => 'status',
                'student_id' => 'student_id',
            ],
        );

        return response()->json($page);
    }

    /**
     * Enroll one or many students in a group (replacing their enrollment for that academic year).
     */
    public function store(Request $request): JsonResponse
    {
        $institutionId = (int) $request->user()->institution_id;

        $data = $request->validate([
            'group_id' => ['required', 'integer', (new Exists('groups', 'id'))->where('institution_id', $institutionId)],
            'student_ids' => ['required', 'array', 'min:1', 'max:500'],
            'student_ids.*' => ['integer', 'distinct'],
        ]);

        $students = User::query()
            ->forInstitution($institutionId)
            ->role('student')
            ->whereKey($data['student_ids'])
            ->get();

        abort_if($students->count() !== count($data['student_ids']), 422, 'One or more students were not found in this institution.');

        $students->each(fn (User $student) => $this->members->enroll($student, (int) $data['group_id']));
        $this->audit->record('enrollment.created', null, $data);

        return response()->json(['data' => ['enrolled' => $students->count()]], 201);
    }

    public function destroy(StudentEnrollment $enrollment): JsonResponse
    {
        $enrollment->update(['status' => 'withdrawn']);
        $this->audit->record('enrollment.withdrawn', $enrollment);

        return response()->json(null, 204);
    }
}
