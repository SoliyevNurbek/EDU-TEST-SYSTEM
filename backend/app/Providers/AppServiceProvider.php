<?php

namespace App\Providers;

use App\Enums\UserRole;
use App\Models\User;
use App\Support\SecurityPolicy;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // N+1 guard: tests fail on lazy loading, local development logs it, production is untouched.
        Model::preventLazyLoading(! $this->app->isProduction());

        if (! $this->app->runningUnitTests()) {
            Model::handleLazyLoadingViolationUsing(fn (Model $model, string $relation) => Log::warning('N+1 lazy loading detected', [
                'model' => $model::class,
                'relation' => $relation,
            ]));
        }

        ResetPassword::createUrlUsing(fn (User $user, string $token): string => rtrim((string) config('app.frontend_url'), '/')
            .'/auth/reset-password?token='.$token.'&email='.urlencode($user->getEmailForPasswordReset()));

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(240)->by($request->user()?->id ?: $request->ip()));
        Password::defaults(fn () => SecurityPolicy::passwordRule());
        config(['session.lifetime' => SecurityPolicy::settings()['session_lifetime_minutes']]);

        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(SecurityPolicy::settings()['max_login_attempts'])
            ->by(strtolower((string) $request->input('login')).'|'.$request->ip()));
        RateLimiter::for('autosave', fn (Request $request) => Limit::perMinute(180)->by((string) $request->user()?->id));

        // Users are not globally scoped (they must resolve before a tenant is known),
        // so role-specific bindings enforce the tenant and role boundary explicitly.
        foreach (['student' => UserRole::Student, 'teacher' => UserRole::Teacher] as $parameter => $role) {
            Route::bind($parameter, function (string $value, $route) use ($role): User {
                $actor = request()->user();

                return User::query()
                    ->whereKey($value)
                    ->when($actor?->institution_id !== null, fn ($query) => $query->where('institution_id', $actor->institution_id))
                    ->role($role->value)
                    ->firstOrFail();
            });
        }
    }
}
