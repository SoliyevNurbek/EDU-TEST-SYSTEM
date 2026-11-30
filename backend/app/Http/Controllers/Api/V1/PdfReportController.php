<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\PlanFeature;
use App\Http\Controllers\Controller;
use App\Models\EduTest;
use App\Models\Group;
use App\Models\User;
use App\Services\PdfRenderer;
use App\Services\PlanLimits;
use App\Services\ReportService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * Server-generated PDF reports (plan feature pdf_reports). Route model binding
 * and the tenant scope keep every report inside the caller's institution.
 */
class PdfReportController extends Controller
{
    public function __construct(private ReportService $reports, private PdfRenderer $pdf, private PlanLimits $limits) {}

    public function student(Request $request, User $student): Response
    {
        $this->authorizeFeature($request);

        return $this->pdf->download('talaba-'.Str::slug($student->name).'.pdf', 'pdf.student', $this->reports->studentReport($student), 'Talaba natijalari', $this->institutionName($request));
    }

    public function group(Request $request, Group $group): Response
    {
        $this->authorizeFeature($request);

        return $this->pdf->download('guruh-'.Str::slug($group->name).'.pdf', 'pdf.group', $this->reports->groupReport($group), 'Guruh o‘zlashtirishi: '.$group->name, $this->institutionName($request));
    }

    public function institution(Request $request): Response
    {
        $this->authorizeFeature($request);

        return $this->pdf->download('tashkilot-hisoboti.pdf', 'pdf.institution', $this->reports->institutionReport((int) $request->user()->institution_id), 'Tashkilot hisoboti', $this->institutionName($request));
    }

    public function teacher(Request $request): Response
    {
        $this->authorizeFeature($request);

        return $this->pdf->download('oqituvchi-hisoboti.pdf', 'pdf.teacher', $this->reports->teacherReport($request->user()), 'O‘qituvchi hisoboti', $this->institutionName($request));
    }

    public function test(Request $request, EduTest $test): Response
    {
        Gate::authorize('view', $test);
        $this->authorizeFeature($request);

        return $this->pdf->download('test-'.Str::slug($test->title).'.pdf', 'pdf.test', $this->reports->testReport($test), 'Test tahlili: '.$test->title, $this->institutionName($request), landscape: true);
    }

    private function authorizeFeature(Request $request): void
    {
        $this->limits->ensureFeature((int) $request->user()->institution_id, PlanFeature::PdfReports);
    }

    private function institutionName(Request $request): string
    {
        return (string) $request->user()->institution?->name;
    }
}
