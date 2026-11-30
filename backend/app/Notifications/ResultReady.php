<?php

namespace App\Notifications;

use App\Models\Result;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * Tells the student that a submitted attempt has been graded. The score is only
 * included when the test allows students to see results.
 */
class ResultReady extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [10, 60, 300];

    public function __construct(public Result $result, public bool $showScore) {}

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
            'kind' => 'result_ready',
            'result_id' => $this->result->id,
            'test_id' => $this->result->test_id,
            'title' => $this->result->test?->title,
            'percentage' => $this->showScore ? $this->result->percentage : null,
        ];
    }
}
