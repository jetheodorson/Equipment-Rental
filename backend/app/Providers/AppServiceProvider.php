<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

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
        $this->configureLoginRateLimiting();
    }

    /**
     * Restrict login requests by IP address and credential combination.
     */
    private function configureLoginRateLimiting(): void
    {
        RateLimiter::for('login', function (Request $request): array {
            $email = $request->input('email');

            $normalizedEmail = is_string($email)
                ? Str::lower(trim($email))
                : '';

            $ip = $request->ip();

            // Avoid storing plaintext email addresses in rate limiter keys.
            $credentialKey = hash('sha256', $normalizedEmail.'|'.$ip);

            $response = static function (
                Request $request,
                array $headers
            ): JsonResponse {
                return response()->json([
                    'error' => 'Too many login attempts. Please try again later.',
                ], 429, $headers);
            };

            return [
                Limit::perMinute(30)
                    ->by('login-ip:'.$ip)
                    ->response($response),

                Limit::perMinute(5)
                    ->by('login-credentials:'.$credentialKey)
                    ->response($response),
            ];
        });
    }
}
