<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * Cookie-based Sanctum SPA authentication. The SPA first calls
 * GET /sanctum/csrf-cookie, then POSTs credentials here; the session cookie
 * authenticates every following /api/v1 request.
 */
class AuthController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function login(LoginRequest $request): JsonResponse
    {
        $identity = (string) $request->validated('login');

        $user = User::query()
            ->where('email', $identity)
            ->orWhere('student_number', $identity)
            ->first();

        if (! $user || ! Hash::check((string) $request->validated('password'), $user->password)) {
            // The identity is logged for brute-force review; the password never is.
            $this->audit->record('auth.login_failed', $user, ['login' => mb_substr($identity, 0, 100)], null, $user?->institution_id);

            throw ValidationException::withMessages(['login' => __('auth.failed')]);
        }

        if (! $user->isActive()) {
            throw ValidationException::withMessages(['login' => 'Your account is disabled.']);
        }

        if ($user->institution_id !== null && ! $user->institution?->isActive()) {
            throw ValidationException::withMessages(['login' => 'Your institution is not active.']);
        }

        // Keep stored hashes on the configured bcrypt cost (Auth::attempt would do this itself).
        if (Hash::needsRehash($user->password)) {
            $user->forceFill(['password' => Hash::make((string) $request->validated('password'))])->save();
        }

        Auth::guard('web')->login($user, $request->boolean('remember'));

        if ($request->hasSession()) {
            $request->session()->regenerate();
        }

        $user->forceFill(['last_login_at' => now()])->save();
        $this->audit->record('auth.login', $user, [], $user);

        return response()->json(['data' => new UserResource($user->load('institution'))]);
    }

    public function me(Request $request): UserResource
    {
        return new UserResource($request->user()->load('institution'));
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::guard('web')->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->json(['message' => 'Logged out.']);
    }

    public function updateProfile(Request $request): UserResource
    {
        $user = $request->user();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32'],
        ]);

        $user->update($data);

        return new UserResource($user->load('institution'));
    }

    public function updatePassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        $request->user()->update(['password' => $data['password']]);
        $this->audit->record('auth.password_changed', $request->user());

        return response()->json(['message' => 'Password updated.']);
    }
}
