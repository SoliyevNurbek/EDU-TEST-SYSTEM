<?php

namespace App\Http\Controllers\Api\V1\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\Institution;
use App\Models\InstitutionDomain;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InstitutionDomainController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function index(Institution $institution): JsonResponse
    {
        return response()->json(['data' => $institution->domains()->orderByDesc('is_primary')->get()]);
    }

    public function store(Request $request, Institution $institution): JsonResponse
    {
        $data = $request->validate([
            'domain' => ['required', 'string', 'max:255', 'regex:/^(?!-)[a-z0-9-]+(\.[a-z0-9-]+)+$/i', 'unique:institution_domains,domain'],
            'is_primary' => ['sometimes', 'boolean'],
        ]);

        $domain = DB::transaction(function () use ($institution, $data) {
            if ($data['is_primary'] ?? false) {
                $institution->domains()->update(['is_primary' => false]);
            }

            return $institution->domains()->create([
                'domain' => strtolower($data['domain']),
                'is_primary' => $data['is_primary'] ?? false,
            ]);
        });

        $this->audit->record('institution.domain_added', $domain, ['domain' => $domain->domain], institutionId: $institution->id);

        return response()->json(['data' => $domain], 201);
    }

    public function update(Request $request, Institution $institution, InstitutionDomain $domain): JsonResponse
    {
        abort_unless($domain->institution_id === $institution->id, 404);

        $data = $request->validate([
            'is_primary' => ['sometimes', 'boolean'],
            'verified' => ['sometimes', 'boolean'],
        ]);

        DB::transaction(function () use ($institution, $domain, $data) {
            if ($data['is_primary'] ?? false) {
                $institution->domains()->whereKeyNot($domain->id)->update(['is_primary' => false]);
            }

            $domain->update([
                'is_primary' => $data['is_primary'] ?? $domain->is_primary,
                'verified_at' => array_key_exists('verified', $data)
                    ? ($data['verified'] ? ($domain->verified_at ?? now()) : null)
                    : $domain->verified_at,
            ]);
        });

        return response()->json(['data' => $domain->refresh()]);
    }

    public function destroy(Institution $institution, InstitutionDomain $domain): JsonResponse
    {
        abort_unless($domain->institution_id === $institution->id, 404);

        $domain->delete();
        $this->audit->record('institution.domain_removed', $domain, ['domain' => $domain->domain], institutionId: $institution->id);

        return response()->json(null, 204);
    }
}
