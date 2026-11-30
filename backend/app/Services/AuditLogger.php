<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;

class AuditLogger
{
    /**
     * @param  array<string, mixed>  $metadata
     */
    public function record(
        string $action,
        ?Model $entity = null,
        array $metadata = [],
        ?User $actor = null,
        ?int $institutionId = null,
    ): AuditLog {
        $actor ??= Auth::user();

        $log = new AuditLog([
            'actor_id' => $actor?->id,
            'action' => $action,
            'entity_type' => $entity ? class_basename($entity) : 'System',
            'entity_id' => $entity?->getKey(),
            'metadata' => $metadata ?: null,
            'ip_address' => Request::ip(),
        ]);

        $log->institution_id = $institutionId
            ?? $actor?->institution_id
            ?? ($entity !== null ? $entity->getAttribute('institution_id') : null);

        $log->save();

        return $log;
    }
}
