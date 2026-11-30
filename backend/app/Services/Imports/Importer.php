<?php

namespace App\Services\Imports;

use App\Models\User;

/**
 * One importable entity. The import service validates every row first and only
 * writes when the whole file is valid, inside a single transaction.
 */
abstract class Importer
{
    /**
     * Template columns: header => example value. Headers ending in "*" are required.
     *
     * @return array<string, string>
     */
    abstract public function columns(): array;

    /**
     * Laravel validation rules for one row.
     *
     * @return array<string, mixed>
     */
    abstract public function rules(User $actor): array;

    /**
     * Converts a validated row into create data, or returns error messages
     * (e.g. unknown group name).
     *
     * @param  array<string, string|null>  $row
     * @return array{data?: array<string, mixed>, errors?: list<string>}
     */
    abstract public function resolve(array $row, User $actor): array;

    /**
     * @param  array<string, mixed>  $data
     */
    abstract public function create(array $data, User $actor): void;

    /**
     * Fills defaults before validation.
     *
     * @param  array<string, string|null>  $row
     * @return array<string, string|null>
     */
    public function normalize(array $row): array
    {
        return $row;
    }

    /**
     * Columns whose values must be unique within the file (case-insensitive).
     *
     * @return list<string>
     */
    public function uniqueInFile(): array
    {
        return [];
    }

    /**
     * PlanLimits resource checked for the number of created rows.
     */
    public function limitedResource(): ?string
    {
        return null;
    }

    /**
     * @return list<string>
     */
    public function headerKeys(): array
    {
        return array_map(fn (string $header) => rtrim($header, '*'), array_keys($this->columns()));
    }
}
