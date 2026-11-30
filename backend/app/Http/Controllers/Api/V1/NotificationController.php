<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\SystemAnnouncement;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;

/**
 * In-app notifications for every role, and announcements: superadmins can
 * address any institution (or all), admins only their own institution.
 */
class NotificationController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function index(Request $request): JsonResponse
    {
        $page = $request->user()->notifications()->latest()->paginate(min(max($request->integer('per_page', 20), 1), 100));

        return response()->json([...$page->toArray(), 'unread_count' => $request->user()->unreadNotifications()->count()]);
    }

    public function markRead(Request $request): JsonResponse
    {
        $data = $request->validate(['ids' => ['sometimes', 'array', 'max:200'], 'ids.*' => ['string', 'uuid']]);

        $request->user()->unreadNotifications()
            ->when(isset($data['ids']), fn ($query) => $query->whereIn('id', $data['ids']))
            ->update(['read_at' => now()]);

        return response()->json(['message' => 'Notifications marked as read.']);
    }

    public function announce(Request $request): JsonResponse
    {
        $actor = $request->user();
        $isSuperadmin = $actor->isSuperadmin();

        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:2000'],
            'role' => ['nullable', Rule::in([UserRole::Admin->value, UserRole::Teacher->value, UserRole::Student->value])],
            'institution_id' => [$isSuperadmin ? 'nullable' : 'prohibited', 'integer', 'exists:institutions,id'],
        ]);

        $institutionId = $isSuperadmin ? ($data['institution_id'] ?? null) : (int) $actor->institution_id;

        $recipients = User::query()
            ->where('status', 'active')
            ->whereKeyNot($actor->id)
            ->when($institutionId !== null, fn ($query) => $query->where('institution_id', $institutionId))
            ->when($institutionId === null, fn ($query) => $query->whereNotNull('institution_id'))
            ->when($data['role'] ?? null, fn ($query, $role) => $query->role($role));

        $count = 0;
        $recipients->chunkById(500, function ($users) use ($data, $actor, &$count) {
            Notification::send($users, new SystemAnnouncement($data['title'], $data['body'], $actor->name));
            $count += $users->count();
        });

        $this->audit->record('notification.announced', null, ['recipients' => $count, 'role' => $data['role'] ?? null, 'institution_id' => $institutionId]);

        return response()->json(['data' => ['recipients' => $count]], 202);
    }
}
