<?php

namespace App\Http\Requests\Concerns;

use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\Unique;

/**
 * Validation helpers that keep `exists` / `unique` checks inside the caller's institution,
 * so IDs from another tenant are rejected exactly like IDs that do not exist.
 */
trait InteractsWithTenant
{
    protected function tenantId(): int
    {
        return (int) $this->user()?->institution_id;
    }

    protected function tenantExists(string $table, string $column = 'id'): Exists
    {
        return (new Exists($table, $column))->where('institution_id', $this->tenantId());
    }

    protected function tenantUnique(string $table, string $column, mixed $ignoreId = null): Unique
    {
        $rule = (new Unique($table, $column))->where('institution_id', $this->tenantId());

        return $ignoreId !== null ? $rule->ignore($ignoreId) : $rule;
    }

    protected function routeKey(string $parameter): mixed
    {
        $value = $this->route($parameter);

        return is_object($value) ? $value->getKey() : $value;
    }
}
