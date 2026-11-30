<?php

namespace App\Services\Imports;

use App\Models\AcademicYear;
use App\Models\Direction;
use App\Models\Group;
use App\Models\User;
use App\Services\PlanLimits;

class GroupImporter extends Importer
{
    /**
     * @var array<string, int>|null
     */
    private ?array $directions = null;

    /**
     * @var array<string, int>|null
     */
    private ?array $years = null;

    public function columns(): array
    {
        return [
            'name*' => 'M-101',
            'direction_code*' => 'EXACT',
            'academic_year*' => '2026-2027',
        ];
    }

    public function rules(User $actor): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'direction_code' => ['required', 'string', 'max:32'],
            'academic_year' => ['required', 'string', 'max:64'],
        ];
    }

    public function resolve(array $row, User $actor): array
    {
        $this->directions ??= Direction::query()->pluck('id', 'code')->mapWithKeys(fn ($id, $code) => [mb_strtoupper($code) => (int) $id])->all();
        $this->years ??= AcademicYear::query()->pluck('id', 'name')->mapWithKeys(fn ($id, $name) => [mb_strtolower($name) => (int) $id])->all();

        $errors = [];
        $directionId = $this->directions[mb_strtoupper($row['direction_code'])] ?? null;
        $yearId = $this->years[mb_strtolower($row['academic_year'])] ?? null;

        if ($directionId === null) {
            $errors[] = "Direction \"{$row['direction_code']}\" was not found.";
        }
        if ($yearId === null) {
            $errors[] = "Academic year \"{$row['academic_year']}\" was not found.";
        }
        if ($errors === [] && Group::query()->where(['name' => $row['name'], 'direction_id' => $directionId, 'academic_year_id' => $yearId])->exists()) {
            $errors[] = "Group \"{$row['name']}\" already exists for this direction and year.";
        }

        return $errors !== [] ? ['errors' => $errors] : ['data' => ['name' => $row['name'], 'direction_id' => $directionId, 'academic_year_id' => $yearId]];
    }

    public function create(array $data, User $actor): void
    {
        Group::query()->create([...$data, 'institution_id' => $actor->institution_id]);
    }

    public function uniqueInFile(): array
    {
        return ['name'];
    }

    public function limitedResource(): ?string
    {
        return PlanLimits::GROUPS;
    }
}
