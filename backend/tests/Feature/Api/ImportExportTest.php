<?php

namespace Tests\Feature\Api;

use App\Jobs\ProcessDataImport;
use App\Models\AcademicYear;
use App\Models\DataImport;
use App\Models\Direction;
use App\Models\Group;
use App\Models\Institution;
use App\Models\Question;
use App\Models\Subject;
use App\Models\TeacherAssignment;
use App\Models\User;
use App\Services\Imports\ImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class ImportExportTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        $this->institution = Institution::factory()->create();
        $this->admin = User::factory()->admin($this->institution)->create();
    }

    /**
     * @param  list<list<string|null>>  $rows  first row is the header
     */
    private function xlsx(array $rows): UploadedFile
    {
        $spreadsheet = new Spreadsheet;
        foreach ($rows as $r => $row) {
            foreach ($row as $c => $value) {
                $spreadsheet->getActiveSheet()->setCellValueExplicit([$c + 1, $r + 1], (string) $value, DataType::TYPE_STRING);
            }
        }
        $path = tempnam(sys_get_temp_dir(), 'xlsx').'.xlsx';
        (new Xlsx($spreadsheet))->save($path);

        return new UploadedFile($path, 'upload.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    private function readDownload(string $content): array
    {
        $path = tempnam(sys_get_temp_dir(), 'dl').'.xlsx';
        file_put_contents($path, $content);

        return IOFactory::load($path)->getActiveSheet()->toArray();
    }

    public function test_valid_student_file_is_imported_with_groups(): void
    {
        $group = Group::factory()->create(['institution_id' => $this->institution->id, 'name' => 'B-202']);

        $this->actingAs($this->admin)->post('/api/v1/admin/imports/students', ['file' => $this->xlsx([
            ['Name*', 'Email*', 'Student number*', 'Phone', 'Group', 'Password'],
            ['Bobur Toshmatov', 'bobur@example.com', 'ST200001', '', 'B-202', 'Secret123!'],
            ['Dilnoza Oʻrinova', 'dilnoza@example.com', 'ST200002', '+998901234567', '', 'Talaba2026'],
        ])], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.created', 2);

        $this->assertTrue(User::query()->where('email', 'bobur@example.com')->first()->enrollments()->where('group_id', $group->id)->exists());
        $this->assertSame('Dilnoza Oʻrinova', User::query()->where('email', 'dilnoza@example.com')->value('name'));
        Storage::disk('local')->assertDirectoryEmpty('imports/'.$this->institution->id);
    }

    public function test_a_file_with_any_invalid_row_writes_nothing_and_reports_every_row(): void
    {
        User::factory()->student($this->institution)->create(['email' => 'taken@example.com']);

        $this->actingAs($this->admin)->post('/api/v1/admin/imports/students', ['file' => $this->xlsx([
            ['name', 'email', 'student_number', 'group', 'password'],
            ['Valid One', 'ok1@example.com', 'ST300001', '', 'Talaba2026'],
            ['Taken Email', 'taken@example.com', 'ST300002', '', 'Talaba2026'],
            ['Dup Number', 'ok3@example.com', 'ST300001', '', 'Talaba2026'],
            ['Ghost Group', 'ok4@example.com', 'ST300004', 'NO-GROUP', 'Talaba2026'],
        ])], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.status', 'failed')
            ->assertJsonPath('data.created', 0)
            ->assertJsonPath('data.failed', 3)
            ->assertJsonPath('data.errors.0.line', 3)
            ->assertJsonPath('data.errors.1.line', 4)
            ->assertJsonPath('data.errors.1.errors.0', 'Duplicate student_number "ST300001" (also on line 2).')
            ->assertJsonPath('data.errors.2.errors.0', 'Group "NO-GROUP" was not found.');

        $this->assertDatabaseMissing('users', ['email' => 'ok1@example.com']);
    }

    public function test_missing_columns_and_plan_limits_reject_the_whole_file(): void
    {
        $this->actingAs($this->admin)->post('/api/v1/admin/imports/students', ['file' => $this->xlsx([['name', 'phone'], ['A', '1']])], ['Accept' => 'application/json'])
            ->assertJsonPath('data.errors.0.errors.0', 'Missing required column(s): email, student_number. Download the template.');

        $limited = Institution::factory()->onPlan(['max_students' => 1, 'features' => ['excel_import']])->create();
        $admin = User::factory()->admin($limited)->create();

        $this->actingAs($admin)->post('/api/v1/admin/imports/students', ['file' => $this->xlsx([
            ['name', 'email', 'student_number'],
            ['A', 'a@example.com', 'ST400001'],
            ['B', 'b@example.com', 'ST400002'],
        ])], ['Accept' => 'application/json'])->assertJsonPath('data.status', 'failed')->assertJsonPath('data.created', 0);

        $this->assertDatabaseMissing('users', ['email' => 'a@example.com']);
    }

    public function test_import_requires_the_plan_feature(): void
    {
        $basic = Institution::factory()->onPlan(['name' => 'Basic', 'features' => []])->create();
        $admin = User::factory()->admin($basic)->create();

        $this->actingAs($admin)->post('/api/v1/admin/imports/students', ['file' => $this->xlsx([['name'], ['x']])], ['Accept' => 'application/json'])
            ->assertJsonValidationErrors('plan');
        $this->getJson('/api/v1/admin/results/export')->assertJsonValidationErrors('plan');
    }

    public function test_teachers_and_groups_import(): void
    {
        Subject::factory()->create(['institution_id' => $this->institution->id, 'code' => 'MATH']);
        Direction::factory()->create(['institution_id' => $this->institution->id, 'code' => 'EXACT']);
        AcademicYear::factory()->create(['institution_id' => $this->institution->id, 'name' => '2026-2027']);

        $this->actingAs($this->admin)->post('/api/v1/admin/imports/teachers', ['file' => $this->xlsx([
            ['name', 'email', 'subjects', 'password'],
            ['Teacher A', 'ta@example.com', 'math', 'Secret123!'],
        ])], ['Accept' => 'application/json'])->assertJsonPath('data.created', 1);
        $this->assertTrue(TeacherAssignment::query()->whereHas('teacher', fn ($q) => $q->where('email', 'ta@example.com'))->exists());

        $this->post('/api/v1/admin/imports/groups', ['file' => $this->xlsx([
            ['name', 'direction_code', 'academic_year'],
            ['E-1', 'EXACT', '2026-2027'],
            ['E-2', 'EXACT', '2026-2027'],
        ])], ['Accept' => 'application/json'])->assertJsonPath('data.created', 2);

        $this->get('/api/v1/admin/imports/questions/template')->assertNotFound();
    }

    public function test_teacher_imports_questions_for_assigned_subjects_only(): void
    {
        $teacher = User::factory()->teacher($this->institution)->create();
        $subject = Subject::factory()->create(['institution_id' => $this->institution->id, 'code' => 'MATH']);
        Subject::factory()->create(['institution_id' => $this->institution->id, 'code' => 'HIST']);
        TeacherAssignment::query()->create(['institution_id' => $this->institution->id, 'teacher_id' => $teacher->id, 'subject_id' => $subject->id]);

        $header = ['subject_code', 'category', 'prompt', 'option_a', 'option_b', 'option_c', 'correct'];

        $this->actingAs($teacher)->post('/api/v1/teacher/imports/questions', ['file' => $this->xlsx([
            $header,
            ['MATH', 'Algebra', '2+2?', '3', '4', '5', 'B'],
            ['MATH', 'Algebra', 'Primes?', '2', '4', '5', 'A,C'],
        ])], ['Accept' => 'application/json'])->assertJsonPath('data.created', 2);

        $multi = Question::query()->where('prompt', 'Primes?')->first();
        $this->assertSame('multiple_choice', $multi->type->value);
        $this->assertSame(['2', '5'], $multi->options->where('is_correct', true)->pluck('text')->values()->all());

        $this->post('/api/v1/teacher/imports/questions', ['file' => $this->xlsx([
            $header,
            ['HIST', '', 'Year?', 'a', 'b', '', 'A'],
            ['MATH', '', 'Bad', 'a', 'b', '', 'D'],
        ])], ['Accept' => 'application/json'])
            ->assertJsonPath('data.created', 0)
            ->assertJsonPath('data.errors.0.errors.0', 'Subject "HIST" does not exist or is not assigned to you.');

        $this->get('/api/v1/teacher/imports/questions/template')->assertOk();
        $this->post('/api/v1/teacher/imports/students', [], ['Accept' => 'application/json'])->assertNotFound();
    }

    public function test_large_files_are_queued_and_processed_by_the_job(): void
    {
        Queue::fake();
        $rows = [['name', 'email', 'student_number', 'password']];
        foreach (range(1, ImportService::SYNC_ROW_LIMIT + 1) as $n) {
            $rows[] = ["Student $n", "bulk$n@example.com", sprintf('BULK%05d', $n), 'Talaba2026'];
        }

        $id = $this->actingAs($this->admin)->post('/api/v1/admin/imports/students', ['file' => $this->xlsx($rows)], ['Accept' => 'application/json'])
            ->assertStatus(202)
            ->assertJsonPath('data.status', 'queued')
            ->json('data.id');

        Queue::assertPushed(ProcessDataImport::class);
        (new ProcessDataImport($id))->handle(app(ImportService::class));

        $this->getJson("/api/v1/admin/imports/$id")->assertJsonPath('data.status', 'completed')->assertJsonPath('data.created', ImportService::SYNC_ROW_LIMIT + 1);
        $this->assertSame(ImportService::SYNC_ROW_LIMIT + 1, User::query()->where('email', 'like', 'bulk%')->count());
    }

    public function test_exports_are_real_xlsx_and_never_contain_formulas(): void
    {
        User::factory()->student($this->institution)->create(['name' => '=HYPERLINK("http://evil")', 'email' => 'evil@example.com']);

        $response = $this->actingAs($this->admin)->get('/api/v1/admin/students/export')
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $rows = $this->readDownload($response->streamedContent());

        $this->assertSame(['Name', 'Email', 'Student number', 'Phone', 'Group', 'Status'], $rows[0]);
        $this->assertSame('=HYPERLINK("http://evil")', $rows[1][0]);

        $path = tempnam(sys_get_temp_dir(), 'dl').'.xlsx';
        file_put_contents($path, $response->streamedContent());
        $cell = IOFactory::load($path)->getActiveSheet()->getCell('A2');
        $this->assertContains($cell->getDataType(), [DataType::TYPE_STRING, DataType::TYPE_INLINE]);
        $this->assertFalse($cell->isFormula());

        $template = $this->readDownload($this->get('/api/v1/admin/imports/students/template')->assertOk()->streamedContent());
        $this->assertSame('name*', $template[0][0]);
    }

    public function test_import_status_is_tenant_isolated(): void
    {
        $other = Institution::factory()->create();
        $foreign = DataImport::query()->withoutGlobalScopes()->create([
            'institution_id' => $other->id, 'user_id' => User::factory()->admin($other)->create()->id,
            'type' => 'students', 'status' => 'completed', 'original_name' => 'x.xlsx',
        ]);

        $this->actingAs($this->admin)->getJson("/api/v1/admin/imports/{$foreign->id}")->assertNotFound();
    }
}
