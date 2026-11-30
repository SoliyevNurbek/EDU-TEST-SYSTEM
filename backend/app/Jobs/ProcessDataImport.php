<?php

namespace App\Jobs;

use App\Models\DataImport;
use App\Models\User;
use App\Services\Imports\ImportService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Auth;
use Throwable;

/**
 * Runs a large spreadsheet import in the background. The importing user is set
 * as the authenticated user so tenant scopes apply exactly as in the request.
 */
class ProcessDataImport implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(public int $importId) {}

    public function handle(ImportService $imports): void
    {
        $import = DataImport::query()->withoutGlobalScopes()->findOrFail($this->importId);
        $user = User::query()->findOrFail($import->user_id);

        Auth::guard('web')->setUser($user);

        $imports->process($import, $user);
    }

    public function failed(?Throwable $exception): void
    {
        DataImport::query()->withoutGlobalScopes()->whereKey($this->importId)->where('status', '!=', 'completed')->update([
            'status' => 'failed',
            'errors' => json_encode([['line' => 0, 'errors' => ['The import job failed. Please try again.']]]),
            'finished_at' => now(),
        ]);
    }
}
