<?php

namespace Tests\Feature\Api;

use App\Models\EduTest;
use App\Models\Group;
use App\Models\Institution;
use App\Models\Question;
use App\Models\StudentEnrollment;
use App\Models\Subject;
use App\Models\User;
use App\Notifications\ResultReady;
use App\Notifications\SystemAnnouncement;
use App\Notifications\TestReminder;
use App\Services\TestAttemptService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private User $student;

    private User $absent;

    private EduTest $test;

    protected function setUp(): void
    {
        parent::setUp();

        $this->institution = Institution::factory()->create();
        $subject = Subject::factory()->create(['institution_id' => $this->institution->id]);
        $group = Group::factory()->create(['institution_id' => $this->institution->id]);
        $this->student = User::factory()->student($this->institution)->create();
        $this->absent = User::factory()->student($this->institution)->create();

        foreach ([$this->student, $this->absent] as $student) {
            StudentEnrollment::query()->create(['institution_id' => $this->institution->id, 'student_id' => $student->id, 'group_id' => $group->id, 'academic_year_id' => $group->academic_year_id]);
        }

        $question = Question::factory()->withOptions()->create(['subject_id' => $subject->id]);
        $this->test = EduTest::factory()->published()->create(['subject_id' => $subject->id, 'question_count' => 1, 'show_results' => true]);
        $this->test->questions()->attach($question->id, ['position' => 1, 'institution_id' => $this->institution->id]);
        $this->test->assignments()->create(['institution_id' => $this->institution->id, 'group_id' => $group->id]);
    }

    public function test_scheduled_reminders_are_sent_once_and_deadline_skips_finished_students(): void
    {
        Notification::fake();

        $this->test->update(['starts_at' => now()->addHours(3), 'ends_at' => now()->addHours(20)]);
        $this->artisan('notifications:test-reminders')->assertSuccessful();
        Notification::assertSentTo([$this->student, $this->absent], TestReminder::class, fn ($n) => $n->kind === 'upcoming');

        $this->artisan('notifications:test-reminders')->assertSuccessful();
        Notification::assertSentToTimes($this->student, TestReminder::class, 2); // upcoming + deadline, nothing repeated

        // 3.5 h: the start time sits mid-way in the one-hour "opened" window, not on its edge.
        $this->travel(210)->minutes();
        $this->actingAs($this->student);
        $engine = app(TestAttemptService::class);
        $engine->submit($engine->start($this->test->fresh(), $this->student));
        $this->app['auth']->forgetGuards();

        $this->artisan('notifications:test-reminders')->assertSuccessful();
        Notification::assertSentTo($this->absent, TestReminder::class, fn ($n) => $n->kind === 'opened');
    }

    public function test_deadline_reminder_only_goes_to_students_without_a_finished_attempt(): void
    {
        Notification::fake();
        $this->test->update(['starts_at' => now()->subDay(), 'ends_at' => now()->addHours(5), 'opened_notified_at' => now()]);

        $this->actingAs($this->student);
        $engine = app(TestAttemptService::class);
        $engine->submit($engine->start($this->test, $this->student));
        $this->app['auth']->forgetGuards();

        $this->artisan('notifications:test-reminders')->assertSuccessful();

        Notification::assertSentTo($this->absent, TestReminder::class, fn ($n) => $n->kind === 'deadline');
        Notification::assertNotSentTo($this->student, TestReminder::class);
        Notification::assertSentTo($this->student, ResultReady::class, fn ($n) => $n->toArray($this->student)['percentage'] !== null);
    }

    public function test_notifications_api_for_every_role_and_announcements(): void
    {
        $admin = User::factory()->admin($this->institution)->create();
        $teacher = User::factory()->teacher($this->institution)->create();
        $foreign = User::factory()->student(Institution::factory()->create())->create();

        $this->actingAs($admin)->postJson('/api/v1/admin/announcements', ['title' => 'Imtihon', 'body' => 'Ertaga soat 9 da', 'role' => 'student'])
            ->assertStatus(202)->assertJsonPath('data.recipients', 2);
        $this->postJson('/api/v1/admin/announcements', ['title' => 'x', 'body' => 'y', 'institution_id' => $foreign->institution_id])
            ->assertJsonValidationErrors('institution_id');

        $this->actingAs($this->student)->getJson('/api/v1/notifications')
            ->assertOk()->assertJsonPath('unread_count', 1)->assertJsonPath('data.0.data.title', 'Imtihon');
        $this->postJson('/api/v1/notifications/read')->assertOk();
        $this->getJson('/api/v1/notifications')->assertJsonPath('unread_count', 0);

        $this->assertSame(0, $foreign->notifications()->count());
        $this->assertSame(0, $teacher->notifications()->count());

        Notification::fake();
        $superadmin = User::factory()->superadmin()->create();
        $this->actingAs($superadmin)->postJson('/api/v1/superadmin/announcements', ['title' => 'Texnik ishlar', 'body' => 'Shanba kuni'])->assertStatus(202);
        Notification::assertSentTo([$admin, $teacher, $this->student, $foreign], SystemAnnouncement::class);
        Notification::assertNotSentTo($superadmin, SystemAnnouncement::class);

        $this->actingAs($this->student)->postJson('/api/v1/admin/announcements', ['title' => 'x', 'body' => 'y'])->assertForbidden();
    }
}
