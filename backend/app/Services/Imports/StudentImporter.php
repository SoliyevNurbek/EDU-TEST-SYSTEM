<?php

namespace App\Services\Imports;

use App\Enums\UserRole;
use App\Models\Group;
use App\Models\User;
use App\Services\MemberService;
use App\Services\PlanLimits;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StudentImporter extends Importer
{
    /**
     * @var array<string, int>|null
     */
    private ?array $groups = null;

    public function __construct(private MemberService $members) {}

    public function columns(): array
    {
        return [
            'name*' => 'Ali Valiyev',
            'email*' => 'ali.valiyev@example.uz',
            'student_number*' => 'ST000101',
            'phone' => '+998901234567',
            'group' => 'M-101',
            'password' => 'Talaba2026 (empty = student number, must meet the password policy)',
        ];
    }

    public function rules(User $actor): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'student_number' => ['required', 'string', 'max:64', Rule::unique('users', 'student_number')],
            'phone' => ['nullable', 'string', 'max:32'],
            'group' => ['nullable', 'string', 'max:255'],
            'password' => ['required', Password::defaults()],
        ];
    }

    /**
     * An empty password defaults to the student number.
     */
    public function normalize(array $row): array
    {
        $row['password'] = ($row['password'] ?? '') !== '' ? $row['password'] : $row['student_number'];

        return $row;
    }

    public function resolve(array $row, User $actor): array
    {
        $groupId = null;

        if (! empty($row['group'])) {
            $this->groups ??= Group::query()->pluck('id', 'name')->mapWithKeys(fn ($id, $name) => [mb_strtolower($name) => (int) $id])->all();
            $groupId = $this->groups[mb_strtolower($row['group'])] ?? null;

            if ($groupId === null) {
                return ['errors' => ["Group \"{$row['group']}\" was not found."]];
            }
        }

        return ['data' => [...$row, 'group_id' => $groupId]];
    }

    public function create(array $data, User $actor): void
    {
        $this->members->createWithoutLimitCheck((int) $actor->institution_id, UserRole::Student, $data);
    }

    public function uniqueInFile(): array
    {
        return ['email', 'student_number'];
    }

    public function limitedResource(): ?string
    {
        return PlanLimits::STUDENTS;
    }
}
