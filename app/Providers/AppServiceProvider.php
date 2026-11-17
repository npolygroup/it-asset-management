<?php

namespace App\Providers;

use App\Contracts\EmployeeDirectory;
use App\Services\Employee\HttpEmployeeDirectory;
use App\Services\Employee\MockEmployeeDirectory;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(EmployeeDirectory::class, function () {
            $cfg = config('itams.employee_api');

            return match ($cfg['driver']) {
                'http' => new HttpEmployeeDirectory((string) $cfg['url'], $cfg['token'], $cfg['timeout']),
                default => new MockEmployeeDirectory(database_path('mock/employee-directory.json')),
            };
        });
    }

    public function boot(): void
    {
        // Outside production: fail loudly on lazy loading, unknown attributes and
        // silently discarded (non-fillable) attributes.
        Model::shouldBeStrict(! $this->app->isProduction());

        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }

        Password::defaults(fn () => Password::min(10)->letters()->mixedCase()->numbers()->symbols());

        Paginator::defaultView('components.ui.pagination');

        // Routes that accept files: per signed-in user (IP as fallback).
        RateLimiter::for('uploads', fn (Request $request) => Limit::perMinute(config('itams.security.uploads_per_minute'))
            ->by($request->user()?->id ?: $request->ip()));
    }
}
