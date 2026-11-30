<?php

namespace App\Models\Concerns;

use App\Models\Institution;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

/**
 * Scopes every query to the authenticated user's institution and stamps the
 * institution on create. Superadmins have no institution and are not scoped,
 * so platform-level endpoints can read across tenants deliberately.
 */
trait BelongsToInstitution
{
    public static function bootBelongsToInstitution(): void
    {
        static::addGlobalScope('institution', function (Builder $builder): void {
            $tenantId = static::currentTenantId();

            if ($tenantId !== null) {
                $builder->where($builder->getModel()->qualifyColumn('institution_id'), $tenantId);
            }
        });

        static::creating(function ($model): void {
            $tenantId = static::currentTenantId();

            if ($tenantId !== null) {
                $model->institution_id = $tenantId;
            }
        });
    }

    public static function currentTenantId(): ?int
    {
        $user = Auth::user();

        if (! $user instanceof User || $user->institution_id === null) {
            return null;
        }

        return (int) $user->institution_id;
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }
}
