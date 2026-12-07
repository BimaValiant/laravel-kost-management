<?php

namespace App\Providers;

use App\Models\Page;
use App\Models\Testimonial;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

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
        RateLimiter::for('midtrans-webhook', function (Request $request) {
            return Limit::perMinute(60)->by($request->ip());
        });

        View::composer(['home', 'public.*'], function ($view) {
            $view->with('footerPages', Page::query()
                ->published()
                ->inFooter()
                ->orderBy('sort_order')
                ->orderBy('title')
                ->get());

            $view->with('testimonials', Testimonial::query()
                ->published()
                ->orderBy('sort_order')
                ->latest('id')
                ->limit(6)
                ->get());
        });
    }
}
