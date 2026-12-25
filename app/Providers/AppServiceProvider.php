<?php

namespace App\Providers;

use App\Services\AccessWindow;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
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
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        RateLimiter::for('login', function (Request $request) {
            $email = Str::transliterate(Str::lower((string) $request->input('email')));

            return Limit::perMinute(5)->by($email.'|'.$request->ip());
        });

        View::composer('layouts.app', function (\Illuminate\View\View $view) {
            $user = Auth::user();
            $accessWindow = app(AccessWindow::class);
            $deadline = $user ? $accessWindow->deadlineFor($user) : null;

            $view->with([
                'accessDeadlineMs' => $deadline ? $deadline->timestamp * 1000 : null,
                'accessWarningSeconds' => $accessWindow->warningThresholdSeconds(),
            ]);
        });
    }
}
