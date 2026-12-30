<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * The path to the "home" route for your application.
     *
     * Typically, users are redirected here after authentication.
     *
     * @var string
     */
    public const HOME = '/home';

    /**
     * Define your route model bindings, pattern filters, and other route configuration.
     *
     * @return void
     */
    public function boot()
    {
        $this->configureRateLimiting();

        $this->routes(function () {
            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/api.php'));

            Route::middleware('web')
                ->group(base_path('routes/web.php'));
        });
    }

    /**
     * Configure the rate limiters for the application.
     *
     * @return void
     */
    protected function configureRateLimiting()
    {
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('mis-json', function (Request $request) {
            return Limit::perMinute(60)->by($request->ip());
        });

        RateLimiter::for('mis-drilldown', function (Request $request) {
            return Limit::perMinute(30)->by($request->ip());
        });

        RateLimiter::for('mis-export', function (Request $request) {
            return Limit::perMinute(10)->by($request->ip());
        });

        RateLimiter::for('workspace-write', function (Request $request) {
            $key = $request->user('workspace')?->id ?: $request->ip();
            return Limit::perMinute(20)->by((string) $key);
        });

        RateLimiter::for('appt-auth', function (Request $request) {
            return Limit::perMinute(10)->by((string) $request->ip());
        });

        RateLimiter::for('appt-captcha', function (Request $request) {
            return Limit::perMinute(15)->by((string) $request->ip());
        });

        RateLimiter::for('appt-json', function (Request $request) {
            $staffId = $request->session()->get('appt_staff_id');
            $key = $staffId ? ('staff:' . $staffId) : ('ip:' . $request->ip());
            return Limit::perMinute(30)->by($key);
        });

        RateLimiter::for('provider-oauth', function (Request $request) {
            return Limit::perMinute(20)->by((string) $request->ip());
        });
    }
}
