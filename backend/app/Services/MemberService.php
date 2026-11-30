<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\Group;
use App\Models\StudentEnrollment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates and updates institution members (students and teachers) and keeps
 * student group enrollments consistent with the chosen group.
 */
class MemberService
{
    public function __construct(private AuditLogger $audit, private PlanLimits $limits) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(int $institutionId, UserRole $role, array $data): User
    {
        $user = DB::transaction(function () use ($institutionId, $role, $data) {
            $this->ensureCapacity($institutionId, $role, 1);

            return $this->createWithoutLimitCheck($institutionId, $role, $data);
        });

        $this->audit->record($role->value.'.created', $user);

        return $user;
    }

    /**
     * Creates the member; the caller is responsible for the plan limit check
     * (bulk imports check the whole batch once, inside their transaction).
     *
     * @param  array<string, mixed>  $data
     */
    public function createWithoutLimitCheck(int $institutionId, UserRole $role, array $data): User
    {
        return DB::transaction(function () use ($institutionId, $role, $data) {
            $user = User::create([
                'institution_id' => $institutionId,
                'name' => $data['name'],
                'email' => $data['email'],
                'student_number' => $data['student_number'] ?? null,
                'phone' => $data['phone'] ?? null,
                'status' => $data['status'] ?? 'active',
                'password' => $data['password'],
            ]);
            $user->assignRole($role->value);

            if ($role === UserRole::Student && ! empty($data['group_id'])) {
                $this->enroll($user, (int) $data['group_id']);
            }

            return $user;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $user, array $data): User
    {
        DB::transaction(function () use ($user, $data) {
            $attributes = collect($data)->only(['name', 'email', 'student_number', 'phone', 'status'])->all();

            if (! empty($data['password'])) {
                $attributes['password'] = $data['password'];
            }

            $user->update($attributes);

            if ($user->hasRole(UserRole::Student->value) && array_key_exists('group_id', $data)) {
                $data['group_id']
                    ? $this->enroll($user, (int) $data['group_id'])
                    : $user->enrollments()->where('status', 'active')->update(['status' => 'withdrawn']);
            }
        });

        $this->audit->record('member.updated', $user, collect($user->getChanges())->except(['password', 'updated_at'])->all());

        return $user;
    }

    /**
     * Enroll the student in the group for that group's academic year, replacing
     * any enrollment the student already has in the same academic year.
     */
    public function enroll(User $student, int $groupId): StudentEnrollment
    {
        $group = Group::query()->findOrFail($groupId);

        if ((int) $group->institution_id !== (int) $student->institution_id) {
            throw ValidationException::withMessages(['group_id' => 'The group belongs to another institution.']);
        }

        return StudentEnrollment::query()->updateOrCreate(
            [
                'institution_id' => $student->institution_id,
                'student_id' => $student->id,
                'academic_year_id' => $group->academic_year_id,
            ],
            ['group_id' => $group->id, 'status' => 'active'],
        );
    }

    /**
     * Plan limit check for members; only students and teachers are limited.
     */
    public function ensureCapacity(int $institutionId, UserRole $role, int $adding): void
    {
        $resource = match ($role) {
            UserRole::Student => PlanLimits::STUDENTS,
            UserRole::Teacher => PlanLimits::TEACHERS,
            default => null,
        };

        if ($resource !== null) {
            $this->limits->ensureCanAdd($institutionId, $resource, $adding);
        }
    }
}
