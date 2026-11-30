<?php

namespace App\Services\Imports;

use App\Enums\UserRole;
use App\Models\Subject;
use App\Models\TeacherAssignment;
use App\Models\User;
use App\Services\MemberService;
use App\Services\PlanLimits;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class TeacherImporter extends Importer
{
    /**
     * @var array<string, int>|null
     */
    private ?array $subjects = null;

    public function __construct(private MemberService $members) {}

    public function columns(): array
    {
        return [
            'name*' => 'Dilnoza Karimova',
            'email*' => 'dilnoza@example.uz',
            'phone' => '+998901112233',
            'subjects' => 'MATH, PHYS',
            'password*' => 'Secret123!',
        ];
    }

    public function rules(User $actor): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'phone' => ['nullable', 'string', 'max:32'],
            'subjects' => ['nullable', 'string', 'max:500'],
            'password' => ['required', Password::defaults()],
        ];
    }

    public function resolve(array $row, User $actor): array
    {
        $this->subjects ??= Subject::query()->pluck('id', 'code')->mapWithKeys(fn ($id, $code) => [mb_strtoupper($code) => (int) $id])->all();
        $codes = array_values(array_filter(array_map(fn ($code) => mb_strtoupper(trim($code)), explode(',', (string) ($row['subjects'] ?? '')))));
        $unknown = array_diff($codes, array_keys($this->subjects));

        if ($unknown !== []) {
            return ['errors' => ['Unknown subject code(s): '.implode(', ', $unknown).'.']];
        }

        return ['data' => [...$row, 'subject_ids' => array_map(fn ($code) => $this->subjects[$code], $codes)]];
    }

    public function create(array $data, User $actor): void
    {
        $teacher = $this->members->createWithoutLimitCheck((int) $actor->institution_id, UserRole::Teacher, $data);

        foreach (array_unique($data['subject_ids']) as $subjectId) {
            TeacherAssignment::query()->create(['institution_id' => $actor->institution_id, 'teacher_id' => $teacher->id, 'subject_id' => $subjectId]);
        }
    }

    public function uniqueInFile(): array
    {
        return ['email'];
    }

    public function limitedResource(): ?string
    {
        return PlanLimits::TEACHERS;
    }
}
