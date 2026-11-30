<?php

namespace App\Notifications;

use App\Models\EduTest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * In-app notice to assigned students that a test is available.
 */
class TestPublished extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [10, 60, 300];

    public function __construct(public EduTest $test) {}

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
            'kind' => 'test_published',
            'test_id' => $this->test->id,
            'title' => $this->test->title,
            'starts_at' => $this->test->starts_at?->toIso8601String(),
            'ends_at' => $this->test->ends_at?->toIso8601String(),
            'duration_minutes' => $this->test->duration_minutes,
        ];
    }
}
