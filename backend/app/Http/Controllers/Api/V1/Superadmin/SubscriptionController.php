<?php

namespace App\Http\Controllers\Api\V1\Superadmin;

use App\Http\Controllers\Controller;
use App\Http\Resources\SubscriptionResource;
use App\Models\Subscription;
use App\Services\AuditLogger;
use App\Support\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SubscriptionController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return SubscriptionResource::collection(ListQuery::paginate(
            Subscription::query()->with(['institution', 'plan']),
            $request,
            sortable: ['starts_at', 'ends_at', 'status'],
            filterable: [
                'status' => 'status',
                'institution_id' => 'institution_id',
                'subscription_plan_id' => 'subscription_plan_id',
            ],
        ));
    }

    /**
     * Starting a subscription cancels any other active subscription of the institution.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'institution_id' => ['required', 'integer', 'exists:institutions,id'],
            'subscription_plan_id' => ['required', 'integer', Rule::exists('subscription_plans', 'id')->where('is_active', true)],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
        ]);

        $subscription = DB::transaction(function () use ($data) {
            Subscription::query()
                ->where('institution_id', $data['institution_id'])
                ->where('status', 'active')
                ->update(['status' => 'cancelled']);

            return Subscription::create([...$data, 'status' => 'active']);
        });

        $this->audit->record('subscription.created', $subscription, [], institutionId: $subscription->institution_id);

        return (new SubscriptionResource($subscription->load(['institution', 'plan'])))->response()->setStatusCode(201);
    }

    public function update(Request $request, Subscription $subscription): SubscriptionResource
    {
        $subscription->update($request->validate([
            'status' => ['sometimes', Rule::in(['active', 'cancelled', 'expired'])],
            'ends_at' => ['sometimes', 'nullable', 'date', 'after:'.$subscription->starts_at->toDateString()],
        ]));

        $this->audit->record('subscription.updated', $subscription, $subscription->getChanges(), institutionId: $subscription->institution_id);

        return new SubscriptionResource($subscription->load(['institution', 'plan']));
    }
}
