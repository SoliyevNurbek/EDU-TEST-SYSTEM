<?php

namespace App\Notifications;

use App\Models\EduTest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * Scheduled reminders about an assigned test: "upcoming" (starts within 24 h),
 * "opened" (start time reached) and "deadline" (closes within 24 h).
 */
class TestReminder extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [10, 60, 300];

    public function __construct(public EduTest $test, public string $kind) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'test_'.$this->kind,
            'test_id' => $this->test->id,
            'title' => $this->test->title,
            'starts_at' => $this->test->starts_at?->toIso8601String(),
            'ends_at' => $this->test->ends_at?->toIso8601String(),
            'duration_minutes' => $this->test->duration_minutes,
        ];
    }
}
