<?php

namespace App\Providers;

use App\Models\Application;
use App\Models\Setting;
use App\Policies\ApplicationPolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Gate::policy(Application::class, ApplicationPolicy::class);

        RateLimiter::for('uploads', static function (Request $request): Limit {
            $perMinute = max(1, (int) config('filesystems.upload_rate_limit_per_minute', 30));
            $key = $request->user()?->id ? 'upload-user:'.$request->user()->id : 'upload-ip:'.$request->ip();

            return Limit::perMinute($perMinute)->by($key);
        });

        // Enforce configurable idle session timeout (Settings -> sessionTimeout in minutes)
        // Runs before Sanctum refreshes last_used_at, and does not affect TransientToken (Sanctum::actingAs).
        Sanctum::authenticateAccessTokensUsing(static function (PersonalAccessToken $accessToken, bool $isValid): bool {
            if (! $isValid) {
                return false;
            }

            $timeoutMinutes = (int) Cache::remember('rptms_session_timeout_minutes', 60, static function (): int {
                try {
                    $setting = Setting::query()->find('rptms');
                    $val = $setting?->value['sessionTimeout'] ?? 30;

                    return is_numeric($val) ? (int) $val : 30;
                } catch (\Throwable) {
                    return 30;
                }
            });

            if ($timeoutMinutes <= 0) {
                return true;
            }

            $lastActivity = $accessToken->last_used_at ?? $accessToken->created_at;
            if ($lastActivity && $lastActivity->lt(now()->subMinutes($timeoutMinutes))) {
                $accessToken->delete();

                return false;
            }

            return true;
        });
    }
}
