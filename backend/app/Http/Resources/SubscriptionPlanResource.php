<?php

namespace App\Http\Resources;

use App\Models\SubscriptionPlan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SubscriptionPlan
 */
class SubscriptionPlanResource extends JsonResource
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
            'price' => (float) $this->price,
            'currency' => $this->currency,
            'billing_period' => $this->billing_period,
            'max_students' => $this->max_students,
            'max_teachers' => $this->max_teachers,
            'max_groups' => $this->max_groups,
            'max_tests' => $this->max_tests,
            'storage_limit_mb' => $this->storage_limit_mb,
            'features' => $this->features ?? [],
            'is_active' => $this->is_active,
            'subscriptions_count' => $this->whenCounted('subscriptions'),
        ];
    }
}
