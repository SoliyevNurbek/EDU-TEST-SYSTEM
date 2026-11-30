<?php

namespace App\Http\Controllers\Api\V1\Superadmin;

use App\Enums\PlanFeature;
use App\Http\Controllers\Controller;
use App\Http\Resources\SubscriptionPlanResource;
use App\Models\SubscriptionPlan;
use App\Services\AuditLogger;
use App\Support\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class SubscriptionPlanController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return SubscriptionPlanResource::collection(ListQuery::paginate(
            SubscriptionPlan::query()->withCount('subscriptions'),
            $request,
            searchable: ['name', 'code'],
            sortable: ['name', 'price', 'created_at'],
            filterable: ['is_active' => 'is_active'],
            defaultSort: 'price',
        ));
    }

    public function store(Request $request): JsonResponse
    {
        $plan = SubscriptionPlan::create($request->validate($this->rules()));
        $this->audit->record('plan.created', $plan);

        return (new SubscriptionPlanResource($plan))->response()->setStatusCode(201);
    }

    public function show(SubscriptionPlan $subscriptionPlan): SubscriptionPlanResource
    {
        return new SubscriptionPlanResource($subscriptionPlan->loadCount('subscriptions'));
    }

    public function update(Request $request, SubscriptionPlan $subscriptionPlan): SubscriptionPlanResource
    {
        $subscriptionPlan->update($request->validate($this->rules($subscriptionPlan)));
        $this->audit->record('plan.updated', $subscriptionPlan, $subscriptionPlan->getChanges());

        return new SubscriptionPlanResource($subscriptionPlan);
    }

    public function destroy(SubscriptionPlan $subscriptionPlan): JsonResponse
    {
        if ($subscriptionPlan->subscriptions()->exists()) {
            return response()->json(['message' => 'This plan has subscriptions; deactivate it instead.'], 409);
        }

        $subscriptionPlan->delete();
        $this->audit->record('plan.deleted', $subscriptionPlan);

        return response()->json(null, 204);
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(?SubscriptionPlan $plan = null): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:64', 'alpha_dash', Rule::unique('subscription_plans', 'code')->ignore($plan)],
            'price' => ['required', 'numeric', 'min:0'],
            'currency' => ['sometimes', 'string', 'size:3'],
            'billing_period' => ['required', Rule::in(['monthly', 'yearly'])],
            'max_students' => ['nullable', 'integer', 'min:1'],
            'max_teachers' => ['nullable', 'integer', 'min:1'],
            'max_groups' => ['nullable', 'integer', 'min:1'],
            'max_tests' => ['nullable', 'integer', 'min:1'],
            'storage_limit_mb' => ['nullable', 'integer', 'min:1'],
            'features' => ['nullable', 'array'],
            'features.*' => ['string', 'distinct', Rule::in(PlanFeature::values())],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
