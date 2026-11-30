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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class QuestionImageTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private User $teacher;

    private Question $question;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        $this->institution = Institution::factory()->create();
        $this->teacher = User::factory()->teacher($this->institution)->create();
        $subject = Subject::factory()->create(['institution_id' => $this->institution->id]);
        TeacherAssignment::query()->create(['institution_id' => $this->institution->id, 'teacher_id' => $this->teacher->id, 'subject_id' => $subject->id]);
        $this->question = Question::factory()->withOptions()->create(['subject_id' => $subject->id, 'created_by' => $this->teacher->id]);
    }

    public function test_teacher_uploads_previews_and_removes_an_image(): void
    {
        $response = $this->actingAs($this->teacher)
            ->post("/api/v1/teacher/questions/{$this->question->id}/image", ['image' => UploadedFile::fake()->image('diagram.png', 400, 300)], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.has_image', true);

        $path = $this->question->fresh()->image_path;
        $this->assertMatchesRegularExpression('#^question-images/'.$this->institution->id.'/[0-9a-f-]{36}\.png$#', $path);
        Storage::disk('local')->assertExists($path);
        $this->assertStringNotContainsString('question-images', $response->getContent());
        $this->assertGreaterThan(0, $this->question->fresh()->image_size);

        $this->get("/api/v1/teacher/questions/{$this->question->id}/image")->assertOk()->assertHeader('content-type', 'image/png');

        $this->deleteJson("/api/v1/teacher/questions/{$this->question->id}/image")->assertOk()->assertJsonPath('data.has_image', false);
        Storage::disk('local')->assertMissing($path);
    }

    public function test_invalid_files_are_rejected(): void
    {
        $this->actingAs($this->teacher);
        $url = "/api/v1/teacher/questions/{$this->question->id}/image";

        $this->post($url, ['image' => UploadedFile::fake()->create('script.php', 10, 'application/x-php')], ['Accept' => 'application/json'])->assertJsonValidationErrors('image');
        $this->post($url, ['image' => UploadedFile::fake()->createWithContent('fake.png', '<?php echo 1;')], ['Accept' => 'application/json'])->assertJsonValidationErrors('image');
        $this->post($url, ['image' => UploadedFile::fake()->image('big.jpg')->size(3000)], ['Accept' => 'application/json'])->assertJsonValidationErrors('image');
        $this->post($url, ['image' => UploadedFile::fake()->image('anim.gif')], ['Accept' => 'application/json'])->assertJsonValidationErrors('image');
    }

    public function test_feature_storage_limit_and_tenant_isolation(): void
    {
        $basic = Institution::factory()->onPlan(['features' => []])->create();
        $basicTeacher = User::factory()->teacher($basic)->create();
        $subject = Subject::factory()->create(['institution_id' => $basic->id]);
        TeacherAssignment::query()->create(['institution_id' => $basic->id, 'teacher_id' => $basicTeacher->id, 'subject_id' => $subject->id]);
        $basicQuestion = Question::factory()->withOptions()->create(['subject_id' => $subject->id, 'created_by' => $basicTeacher->id]);

        // Fixtures are created before acting as anyone: the tenant hook stamps the
        // authenticated user's institution on every created tenant record.
        $tiny = Institution::factory()->onPlan(['features' => ['question_images'], 'storage_limit_mb' => 1])->create();
        $tinyTeacher = User::factory()->teacher($tiny)->create();
        $tinySubject = Subject::factory()->create(['institution_id' => $tiny->id]);
        TeacherAssignment::query()->create(['institution_id' => $tiny->id, 'teacher_id' => $tinyTeacher->id, 'subject_id' => $tinySubject->id]);
        $tinyQuestion = Question::factory()->withOptions()->create(['subject_id' => $tinySubject->id, 'created_by' => $tinyTeacher->id]);
        Question::factory()->create(['subject_id' => $tinySubject->id, 'created_by' => $tinyTeacher->id, 'image_path' => 'x', 'image_size' => 1048000]);

        $this->actingAs($basicTeacher)->post("/api/v1/teacher/questions/{$basicQuestion->id}/image", ['image' => UploadedFile::fake()->image('a.png')], ['Accept' => 'application/json'])
            ->assertJsonValidationErrors('plan');

        // Another tenant's teacher cannot upload to or read this institution's question.
        $this->post("/api/v1/teacher/questions/{$this->question->id}/image", ['image' => UploadedFile::fake()->image('a.png')], ['Accept' => 'application/json'])->assertNotFound();
        $this->get("/api/v1/teacher/questions/{$this->question->id}/image")->assertNotFound();

        $this->actingAs($tinyTeacher)->post("/api/v1/teacher/questions/{$tinyQuestion->id}/image", ['image' => UploadedFile::fake()->image('a.png', 800, 800)], ['Accept' => 'application/json'])
            ->assertJsonPath('errors.plan.0', 'Storage limit of 1 MB reached for the "'.$tiny->subscriptions()->where('status', 'active')->first()->plan->name.'" plan.');
    }

    public function test_students_see_images_only_through_their_own_attempt_and_snapshot_survives_replacement(): void
    {
        $this->actingAs($this->teacher)->post("/api/v1/teacher/questions/{$this->question->id}/image", ['image' => UploadedFile::fake()->image('v1.jpg')], ['Accept' => 'application/json'])->assertOk();
        $originalPath = $this->question->fresh()->image_path;

        $group = Group::factory()->create(['institution_id' => $this->institution->id]);
        $student = User::factory()->student($this->institution)->create();
        StudentEnrollment::query()->create(['institution_id' => $this->institution->id, 'student_id' => $student->id, 'group_id' => $group->id, 'academic_year_id' => $group->academic_year_id]);
        $test = EduTest::factory()->published()->create(['subject_id' => $this->question->subject_id, 'created_by' => $this->teacher->id, 'question_count' => 1]);
        $test->questions()->attach($this->question->id, ['position' => 1, 'institution_id' => $this->institution->id]);
        $test->assignments()->create(['institution_id' => $this->institution->id, 'group_id' => $group->id]);

        $start = $this->actingAs($student)->postJson("/api/v1/student/tests/{$test->id}/attempts")->assertCreated();
        $imageUrl = $start->json('data.questions.0.image_url');
        $this->assertNotNull($imageUrl);
        $this->assertStringNotContainsString('question-images', $start->getContent());
        $this->get($imageUrl)->assertOk();

        $intruder = User::factory()->student($this->institution)->create();
        $this->actingAs($intruder)->get($imageUrl)->assertForbidden();

        // Replacing the image keeps the file the student's attempt refers to.
        $this->actingAs($this->teacher)->post("/api/v1/teacher/questions/{$this->question->id}/image", ['image' => UploadedFile::fake()->image('v2.jpg')], ['Accept' => 'application/json'])->assertOk();
        Storage::disk('local')->assertExists($originalPath);
        $this->actingAs($student)->get($imageUrl)->assertOk();
    }
}
