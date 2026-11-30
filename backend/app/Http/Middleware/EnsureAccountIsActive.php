<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rejects requests from disabled accounts, and from tenant users whose
 * institution has been suspended, even if they still hold a valid session.
 */
class EnsureAccountIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! $user->isActive()) {
            abort(403, 'Your account is disabled.');
        }

        if ($user && $user->institution_id !== null) {
            $institution = $user->institution;

            if (! $institution || ! $institution->isActive()) {
                abort(403, 'Your institution is not active.');
            }
        }

        return $next($request);
    }
}
