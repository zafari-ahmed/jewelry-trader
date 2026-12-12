<?php

namespace App\Providers;

use App\Models\Location;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\TransferRequest;
use App\Models\Setting;
use App\Models\User;
use App\Observers\AuditableObserver;
use App\Services\Payments\Stripe\StripeApi;
use App\Services\Payments\Stripe\StripeApiClient;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // The only place the Stripe SDK is bound; tests swap this for a double.
        $this->app->bind(StripeApi::class, StripeApiClient::class);

        // Keyword search by default; natural language when that capability is
        // switched on. The contract is identical either way, so nothing that
        // searches has to know which is in use.
        $this->app->bind(\App\Services\Search\Contracts\ProductSearchService::class, function ($app) {
            return \App\Models\Setting::enabled('ai.enabled') && \App\Models\Setting::enabled('ai.search')
                ? $app->make(\App\Services\AI\Providers\HttpSearchProvider::class)
                : $app->make(\App\Services\Search\KeywordProductSearch::class);
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Keeps layouts at resources/views/layouts/ (as CLAUDE.md Module 0c specifies)
        // while still resolving as <x-layouts.admin> slot components.
        Blade::anonymousComponentPath(resource_path('views/layouts'), 'layouts');

        $this->bootAuditing();
        $this->bootBusinessTimezone();
    }

    /**
     * Run the application on the shop's own clock.
     *
     * The timezone setting existed from Module 1 and was read by nothing, so
     * every date in the system rendered in UTC: a sale rung up at four in the
     * afternoon in California appeared on the next day's figures.
     *
     * The shop's clock is the right one here rather than UTC, because almost
     * every number this system produces is bounded by a business day — the
     * dashboard's takings, the daily and weekly commission periods, the
     * return window. Those have to break where the shop closes, not where
     * Greenwich does.
     *
     * Guarded on every side: this runs before migrations on a fresh install,
     * and a settings table that does not exist yet must not stop the console
     * booting.
     */
    private function bootBusinessTimezone(): void
    {
        try {
            $timezone = (string) Setting::get('general.timezone', config('app.timezone'));

            if ($timezone === '' || ! in_array($timezone, timezone_identifiers_list(), true)) {
                return;
            }

            config(['app.timezone' => $timezone]);
            date_default_timezone_set($timezone);
        } catch (\Throwable) {
            // No settings table yet, or no database at all. UTC will do.
        }
    }

    /**
     * Rule 3.5: every state-changing action is logged, no role exempt.
     * Every audited model is listed here.
     */
    private function bootAuditing(): void
    {
        foreach ([Setting::class, Location::class, User::class, Payment::class,
            Product::class, Order::class, Customer::class, TransferRequest::class] as $model) {
            $model::observe(AuditableObserver::class);
        }
    }
}
