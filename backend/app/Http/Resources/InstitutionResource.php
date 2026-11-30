<?php

namespace App\Http\Resources;

use App\Models\Institution;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Institution
 */
class InstitutionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'code' => $this->code,
            'email' => $this->email,
            'phone' => $this->phone,
            'address' => $this->address,
            'timezone' => $this->timezone,
            'locale' => $this->locale,
            'status' => $this->status,
            'users_count' => $this->whenCounted('users'),
            'domains' => $this->whenLoaded('domains', fn () => $this->domains->map(fn ($domain) => [
                'id' => $domain->id,
                'domain' => $domain->domain,
                'is_primary' => $domain->is_primary,
                'verified_at' => $domain->verified_at?->toIso8601String(),
            ])->values()),
            'active_subscription' => $this->whenLoaded('activeSubscription', fn () => $this->activeSubscription
                ? new SubscriptionResource($this->activeSubscription->loadMissing('plan'))
                : null),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
