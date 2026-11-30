<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\PlanFeature;
use App\Http\Controllers\Controller;
use App\Models\DataImport;
use App\Services\Imports\ImportService;
use App\Services\PlanLimits;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Spreadsheet imports. Admins import students, teachers and groups; teachers
 * import questions. Requires the plan's excel_import feature.
 */
class ImportController extends Controller
{
    /**
     * @var array<string, list<string>>
     */
    private const TYPES_BY_ROLE = [
        'admin' => ['students', 'teachers', 'groups'],
        'teacher' => ['questions'],
    ];

    public function __construct(private ImportService $imports, private PlanLimits $limits) {}

    public function template(Request $request, string $type): StreamedResponse
    {
        $this->authorizeType($request, $type);

        return $this->imports->template($type);
    }

    public function store(Request $request, string $type): JsonResponse
    {
        $this->authorizeType($request, $type);
        $this->limits->ensureFeature((int) $request->user()->institution_id, PlanFeature::ExcelImport);

        $request->validate([
            'file' => ['required', 'file', 'max:10240', 'mimes:xlsx,csv,txt', 'mimetypes:application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/zip,application/octet-stream,text/csv,text/plain'],
        ]);

        $import = $this->imports->start($type, $request->file('file'), $request->user());

        return response()->json(['data' => $import->report()], $import->status === 'queued' ? 202 : 200);
    }

    public function show(Request $request, DataImport $import): JsonResponse
    {
        abort_unless((int) $import->user_id === (int) $request->user()->id || $request->user()->hasRole('admin'), 404);

        return response()->json(['data' => $import->report()]);
    }

    private function authorizeType(Request $request, string $type): void
    {
        $role = $request->user()->primaryRole();

        abort_unless(in_array($type, self::TYPES_BY_ROLE[$role] ?? [], true), 404);
    }
}
