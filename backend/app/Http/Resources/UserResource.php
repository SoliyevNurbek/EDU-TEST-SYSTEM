<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'student_number' => $this->student_number,
            'phone' => $this->phone,
            'status' => $this->status,
            'role' => $this->primaryRole(),
            'institution_id' => $this->institution_id,
            'institution' => $this->whenLoaded('institution', fn () => $this->institution ? [
                'id' => $this->institution->id,
                'name' => $this->institution->name,
                'code' => $this->institution->code,
            ] : null),
            'groups' => $this->whenLoaded('enrollments', fn () => $this->enrollments
                ->filter(fn ($enrollment) => $enrollment->relationLoaded('group') && $enrollment->group)
                ->map(fn ($enrollment) => [
                    'id' => $enrollment->group->id,
                    'name' => $enrollment->group->name,
                    'enrollment_id' => $enrollment->id,
                ])
                ->values()),
            'assignments' => $this->whenLoaded('teacherAssignments', fn () => $this->teacherAssignments->map(fn ($assignment) => [
                'id' => $assignment->id,
                'subject' => $assignment->subject?->only(['id', 'name']),
                'group' => $assignment->group?->only(['id', 'name']),
            ])->values()),
            'last_login_at' => $this->last_login_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
