<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use App\Services\ImageUploadService;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Gate;
use App\Services\XboxOrderSaleService;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        if ( app()->environment('local') ) {
            $this->app->register(\Barryvdh\LaravelIdeHelper\IdeHelperServiceProvider::class);
            // Register ImageUploadService as a singleton
            $this->app->singleton(
                ImageUploadService::class,
                function ($app) {
                    return new ImageUploadService();
                }
            );
        }

        // Behind a TLS-terminating proxy (e.g. staging Traefik) the request looks like plain http,
        // so generated URLs would be blocked as mixed content on https pages.
        if ( $this->app->environment('production') || str_starts_with((string) config('app.url'), 'https://') ) {
            \URL::forceScheme('https');
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::define('xbox-enabled', function ($user = null) {
            return XboxOrderSaleService::enabled();
        });

        // API rate limiter (moved from RouteServiceProvider for Laravel 11+)
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        // Manager email OTP issue (per IP + email)
        RateLimiter::for('auth-otp', function (Request $request) {
            $perMinute = max(1, (int) config('auth_otp.issue_per_minute', 5));
            $email = strtolower(trim((string) $request->input('email', '')));

            return Limit::perMinute($perMinute)->by($request->ip().'|'.$email);
        });

        // OTP verify guesses (per IP)
        RateLimiter::for('auth-otp-verify', function (Request $request) {
            return Limit::perMinute(12)->by($request->ip());
        });

        // Manager phone/password login (per IP)
        RateLimiter::for('auth-password', function (Request $request) {
            return Limit::perMinute(12)->by($request->ip());
        });

        // Google Authenticator guesses during manager login (per IP)
        RateLimiter::for('auth-totp', function (Request $request) {
            return Limit::perMinute(10)->by($request->ip());
        });

        // Manager gift-card sales (per staff user, fall back to IP)
        RateLimiter::for('sell-card', function (Request $request) {
            $key = $request->user('admin')?->id ?: $request->ip();

            return Limit::perMinute(20)->by('sell-card|'.$key);
        });

        // Paginator links default to the raw request URL, which ignores forceScheme('https') above;
        // behind the proxy that yields http:// page links that browsers block as mixed content.
        Paginator::currentPathResolver(fn () => url()->current());

        // Register Model Observers for automatic cache invalidation
        $this->registerModelObservers();

        // Optimize: Prevent lazy loading to catch N+1 query problems
        // Only enable in truly local development (not staging/production)
        if ( app()->environment('local') && app()->runningInConsole() === false ) {
            // Temporarily disabled to avoid breaking staging environment
            // Model::preventLazyLoading(true);
            // Model::preventSilentlyDiscardingAttributes(true);
            // Model::preventAccessingMissingAttributes(true);
        }

        // Log slow queries in non-production environments
        if ( app()->environment('local') ) {
            DB::listen(
                function ($query) {
                    if ( $query->time > 1000 ) {
                        Log::warning(
                            'Slow Query Detected',
                            array(
                                'sql'      => $query->sql,
                                'bindings' => $query->bindings,
                                'time'     => $query->time . 'ms',
                            )
                        );
                    }
                }
            );
        }

        // Note: Connection timeout and pooling are handled in config/database.php
    }

    /**
     * Register model observers for automatic cache invalidation
     *
     * @return void
     */
    protected function registerModelObservers(): void
    {
        \App\Models\Order::observe(\App\Observers\OrderObserver::class);
        \App\Models\User::observe(\App\Observers\UserObserver::class);
        \App\Models\Account::observe(\App\Observers\AccountObserver::class);
        \App\Models\XboxAccount::observe(\App\Observers\XboxAccountObserver::class);
        \App\Models\Card::observe(\App\Observers\CardObserver::class);
        \App\Models\Game::observe(\App\Observers\GameObserver::class);
        \App\Models\CardCategory::observe(\App\Observers\CardCategoryObserver::class);
        \App\Models\DeviceRepair::observe(\App\Observers\DeviceRepairObserver::class);
    }
}
