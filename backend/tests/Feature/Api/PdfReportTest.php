<?php

namespace Tests\Feature\Api;

use App\Models\EduTest;
use App\Models\Group;
use App\Models\Institution;
use App\Models\Question;
use App\Models\StudentEnrollment;
use App\Models\Subject;
use App\Models\TeacherAssignment;
use App\Models\User;
use App\Services\PdfRenderer;
use App\Services\ReportService;
use App\Services\TestAttemptService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PdfReportTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private User $admin;

    private User $teacher;

    private User $student;

    private Group $group;

    private EduTest $test;

    protected function setUp(): void
    {
        parent::setUp();

        $this->institution = Institution::factory()->create(['name' => 'Toshkent Oʻquv Markazi']);
        $this->admin = User::factory()->admin($this->institution)->create();
        $this->teacher = User::factory()->teacher($this->institution)->create();
        $this->student = User::factory()->student($this->institution)->create(['name' => 'Gʻulom Shoʻrayev']);
        $subject = Subject::factory()->create(['institution_id' => $this->institution->id]);
        $this->group = Group::factory()->create(['institution_id' => $this->institution->id]);
        TeacherAssignment::query()->create(['institution_id' => $this->institution->id, 'teacher_id' => $this->teacher->id, 'subject_id' => $subject->id]);
        StudentEnrollment::query()->create(['institution_id' => $this->institution->id, 'student_id' => $this->student->id, 'group_id' => $this->group->id, 'academic_year_id' => $this->group->academic_year_id]);

        $question = Question::factory()->withOptions()->create(['subject_id' => $subject->id, 'created_by' => $this->teacher->id, 'prompt' => 'Oʻzbekiston poytaxti?']);
        $this->test = EduTest::factory()->published()->create(['subject_id' => $subject->id, 'created_by' => $this->teacher->id, 'question_count' => 1, 'title' => 'Haftalik sinov']);
        $this->test->questions()->attach($question->id, ['position' => 1, 'institution_id' => $this->institution->id]);
        $this->test->assignments()->create(['institution_id' => $this->institution->id, 'group_id' => $this->group->id]);

        $this->actingAs($this->student);
        $engine = app(TestAttemptService::class);
        $attempt = $engine->start($this->test, $this->student);
        $engine->autosave($attempt, $question->id, [$question->options->firstWhere('is_correct', true)->id], 'k');
        $engine->submit($attempt);
    }

    private function assertPdf($response): string
    {
        $response->assertOk()->assertHeader('content-type', 'application/pdf');
        $content = $response->getContent();
        $this->assertStringStartsWith('%PDF-', $content);
        $this->assertStringContainsString('DejaVuSans', $content, 'The Unicode font must be embedded.');

        return $content;
    }

    public function test_admin_downloads_institution_group_and_student_reports(): void
    {
        $this->actingAs($this->admin);

        $this->assertPdf($this->get('/api/v1/admin/reports/institution.pdf'));
        $this->assertPdf($this->get("/api/v1/admin/reports/groups/{$this->group->id}.pdf"));
        $student = $this->get("/api/v1/admin/reports/students/{$this->student->id}.pdf");
        $this->assertPdf($student);
        $student->assertHeader('content-disposition', 'attachment; filename="talaba-gulom-shorayev.pdf"');
    }

    public function test_teacher_downloads_test_analytics_and_summary(): void
    {
        $this->actingAs($this->teacher);

        $this->assertPdf($this->get("/api/v1/teacher/tests/{$this->test->id}/report.pdf"));
        $this->assertPdf($this->get('/api/v1/teacher/reports/summary.pdf'));
    }

    public function test_report_aggregates_cover_every_result_in_scope(): void
    {
        $this->app['auth']->forgetGuards();
        $second = User::factory()->student($this->institution)->create(['name' => 'Aziza Karimova']);
        StudentEnrollment::query()->create(['institution_id' => $this->institution->id, 'student_id' => $second->id, 'group_id' => $this->group->id, 'academic_year_id' => $this->group->academic_year_id]);

        $this->actingAs($second);
        $engine = app(TestAttemptService::class);
        $engine->submit($engine->start($this->test, $second));

        $this->actingAs($this->admin);
        $reports = app(ReportService::class);

        $institution = $reports->institutionReport($this->institution->id);
        $this->assertSame(['count' => 2, 'average' => 50.0, 'best' => 100.0, 'worst' => 0.0, 'passed' => null], $institution['summary']);
        $this->assertSame(2, $institution['students_tested']);
        $this->assertSame(1, $institution['tests']);
        $this->assertSame([['name' => $this->test->subject->name, 'results' => 2, 'average' => 50.0]], $institution['by_subject']->all());

        $group = $reports->groupReport($this->group);
        $this->assertSame(['count' => 2, 'average' => 50.0, 'best' => 100.0, 'worst' => 0.0, 'passed' => null], $group['summary']);
        $this->assertSame([
            ['name' => 'Aziza Karimova', 'student_number' => $second->student_number, 'tests' => 1, 'average' => 0.0, 'best' => 0.0],
            ['name' => 'Gʻulom Shoʻrayev', 'student_number' => $this->student->student_number, 'tests' => 1, 'average' => 100.0, 'best' => 100.0],
        ], $group['students']->all());

        $this->assertSame(2, $reports->teacherReport($this->teacher)['summary']['count']);
    }

    public function test_report_html_keeps_uzbek_characters_and_has_page_numbers(): void
    {
        $this->actingAs($this->admin);
        $html = view('pdf.student', [
            ...app(ReportService::class)->studentReport($this->student),
            'title' => 'Talaba natijalari', 'institutionName' => $this->institution->name, 'generatedAt' => now()->format('d.m.Y H:i'),
        ])->render();

        $this->assertStringContainsString('Gʻulom Shoʻrayev', $html);
        $this->assertStringContainsString('Toshkent Oʻquv Markazi', $html);
        $this->assertStringContainsString('Haftalik sinov', $html);

        $pdf = app(PdfRenderer::class)->render('pdf.student', app(ReportService::class)->studentReport($this->student), 'Talaba natijalari', $this->institution->name);
        $this->assertGreaterThan(2000, strlen($pdf));
    }

    public function test_reports_require_feature_and_respect_tenancy_and_roles(): void
    {
        // setUp ends authenticated; the tenant hook would stamp that tenant on new fixtures.
        $this->app['auth']->forgetGuards();

        $other = Institution::factory()->create();
        $foreignGroup = Group::factory()->create(['institution_id' => $other->id]);
        $foreignStudent = User::factory()->student($other)->create();
        $basic = Institution::factory()->onPlan(['features' => []])->create();
        $basicAdmin = User::factory()->admin($basic)->create();

        $this->actingAs($this->admin)->get("/api/v1/admin/reports/groups/{$foreignGroup->id}.pdf")->assertNotFound();
        $this->get("/api/v1/admin/reports/students/{$foreignStudent->id}.pdf")->assertNotFound();

        $this->actingAs($basicAdmin)->getJson('/api/v1/admin/reports/institution.pdf')->assertJsonValidationErrors('plan');
        $this->actingAs($this->student)->get('/api/v1/admin/reports/institution.pdf')->assertForbidden();
    }
}
