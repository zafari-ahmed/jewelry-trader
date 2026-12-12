<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Webhooks\StripeWebhookController;
use App\Livewire\Customers;
use App\Livewire\Inventory;
use App\Livewire\Orders;
use App\Livewire\Pos;
use App\Livewire\Settings;
use App\Livewire\Shop;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public storefront (Module 7 replaces these with real components)
|--------------------------------------------------------------------------
*/
Route::get('/', function () {
    // Only listed, in-stock pieces are ever public (Module 7 acceptance).
    $listed = \App\Models\Product::query()->publiclyVisible()->with(['currentPricing', 'primaryImage']);

    return view('storefront.home', [
        'hero' => (clone $listed)->latest('id')->first(),
        'recent' => (clone $listed)->latest('id')->take(4)->get(),
        'periods' => (clone $listed)->whereNotNull('style_period')
            ->get()
            ->groupBy('style_period')
            ->map->count()
            ->sortDesc()
            ->take(4),
    ]);
})->name('shop.home');
Route::get('/collection', Shop\Catalog::class)->name('shop.catalog');
Route::get('/piece/{product}', Shop\ProductDetail::class)->name('shop.product');
Route::get('/cart', Shop\Cart::class)->name('shop.cart');
Route::get('/checkout', Shop\Checkout::class)->name('shop.checkout');
Route::get('/account', Shop\Account::class)->name('shop.account');
Route::get('/order/{order:order_number}', function (\App\Models\Order $order) {
    // A customer may only see their own order; a guest sees it once, from the
    // redirect that follows their payment.
    abort_unless(
        auth('customer')->id() === $order->customer_id || session()->pull('shop.just_ordered') === $order->order_number,
        404,
    );

    return view('shop.confirmation', ['order' => $order->load('items', 'customer')]);
})->name('shop.confirmation');

/*
|--------------------------------------------------------------------------
| Gateway webhooks — signed, stateless, no CSRF token
|--------------------------------------------------------------------------
*/
Route::post('/webhooks/stripe', StripeWebhookController::class)
    ->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class])
    ->name('webhooks.stripe');

/*
|--------------------------------------------------------------------------
| Auth
|--------------------------------------------------------------------------
*/
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');
});

Route::post('/logout', [LoginController::class, 'destroy'])->middleware('auth')->name('logout');

Route::middleware('auth')->prefix('two-factor')->name('two-factor.')->group(function () {
    Route::get('/setup', \App\Livewire\Auth\TwoFactorSetup::class)->name('setup');
    Route::get('/challenge', \App\Livewire\Auth\TwoFactorChallenge::class)->name('challenge');
});

/*
|--------------------------------------------------------------------------
| Admin panel
|--------------------------------------------------------------------------
| Rule 3.6: every route carries its permission, and each Livewire component
| re-checks on mount and on save. The middleware is the outer gate, not the
| only one.
*/
Route::middleware('auth')->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', \App\Livewire\Admin\Dashboard::class)->name('dashboard');
    Route::get('/inventory', Inventory\ProductList::class)->middleware('permission:view-products')->name('inventory');
    Route::get('/inventory/create', Inventory\ProductIntake::class)->middleware('permission:manage-products')->name('inventory.create');
    Route::get('/inventory/{product}/edit', Inventory\ProductIntake::class)->middleware('permission:view-products')->name('inventory.edit');
    Route::get('/inventory/{product}/quality', \App\Livewire\Quality\GaugePage::class)->middleware('permission:view-products')->name('inventory.quality');
    Route::get('/customers', Customers\CustomerList::class)->middleware('permission:view-customers')->name('customers');
    Route::get('/orders', Orders\OrderList::class)->middleware('permission:view-orders')->name('orders');

    /*
     * A printable address label for a web order.
     *
     * Not carrier postage: it carries no tracking and buys no service. It
     * puts the delivery address on 4x6 stock so a packed piece can go out
     * without anybody copying an address by hand off a screen.
     */
    Route::get('/orders/{order}/shipping-label', function (\App\Models\Order $order) {
        abort_unless(auth()->user()->can('view', $order), 403);

        $order->load(['items', 'customer', 'location']);

        $to = \App\Support\PostalAddress::fromArray($order->customer?->address);

        abort_if($to->isEmpty(), 404, 'This order has no delivery address on file.');

        $from = $order->location;

        return view('orders.shipping-label', [
            'order' => $order,
            'to' => ['name' => $order->customer?->name ?? 'Customer', 'lines' => $to->lines()],
            'from' => [
                'name' => \App\Models\Setting::get('general.company_name', 'Jewelry Trader'),
                'lines' => \App\Support\PostalAddress::fromArray([
                    'street' => $from?->street,
                    'city' => $from?->city,
                    'state' => $from?->state,
                    'postal_code' => $from?->postal_code,
                ])->lines(),
            ],
        ]);
    })->middleware('permission:view-orders')->name('orders.shipping-label');
    Route::get('/review', Inventory\ReviewQueue::class)->middleware('permission:view-products')->name('review');
    Route::get('/override', \App\Livewire\Admin\OverridesAndLocks::class)->middleware('permission:request-override')->name('override');
    Route::get('/commission', \App\Livewire\Admin\CommissionReport::class)->middleware('permission:view-own-commission')->name('commission');
    Route::get('/audit', \App\Livewire\Admin\AuditLogViewer::class)->middleware('permission:view-audit-log')->name('audit');
    Route::get('/staff', \App\Livewire\Admin\StaffList::class)->middleware('permission:manage-users')->name('staff');
    Route::get('/roles', \App\Livewire\Admin\RolesPermissions::class)->middleware('permission:manage-roles')->name('roles');

    // Internal reference material. Deliberately not under settings: an
    // appraiser who may not touch configuration still needs the cheat sheet.
    Route::view('/resources', 'admin.resources')
        ->middleware('permission:view-products')
        ->name('resources');

    // Phase 2 placeholders: the nav item exists and explains itself; the
    // module behind it arrives later (Module 11).
    Route::get('/phase-2/{feature}', \App\Livewire\Admin\Phase2Placeholder::class)->name('phase2');

    // Rate proposals sit outside the settings group deliberately: the
    // appraiser holds the veto on rate changes but has no business editing
    // payment keys, so this is gated on its own permission rather than on
    // blanket settings access.
    Route::get('/appraisal-requests', \App\Livewire\Shop\AppraisalRequests::class)
        ->middleware('permission:handle-appraisal-requests')
        ->name('appraisal-requests');

    Route::get('/pricing', \App\Livewire\Pricing\ControlPanel::class)
        ->middleware('permission:manage-settings')
        ->name('pricing.control');

    Route::get('/pricing/proposals', Settings\RateProposals::class)
        ->middleware('permission:review-rate-proposals')
        ->name('pricing.proposals');

    Route::prefix('settings')->name('settings')->group(function () {
        Route::view('/', 'admin.settings.index')->middleware('permission:manage-settings|view-settings');

        Route::middleware('permission:manage-settings')->group(function () {
            Route::get('/general', Settings\General::class)->name('.general');
            Route::get('/locations', Settings\Locations::class)->middleware('permission:manage-locations')->name('.locations');
            Route::get('/payments', Settings\Payments::class)->middleware('permission:manage-payments-config')->name('.payments');
            Route::get('/ai', Settings\Ai::class)->middleware('permission:manage-ai-config')->name('.ai');
            Route::get('/security', Settings\Security::class)->middleware('permission:manage-security-config')->name('.security');
            Route::get('/commission', Settings\Commission::class)->middleware('permission:manage-commission-config')->name('.commission');
            Route::get('/flags', Settings\FeatureFlags::class)->middleware('permission:manage-feature-flags')->name('.flags');
            Route::get('/field-rules', Settings\FieldRules::class)->middleware('permission:manage-field-rules')->name('.field-rules');
            Route::get('/pricing', Settings\Pricing::class)->name('.pricing');
            Route::get('/quality', Settings\QualityControl::class)->name('.quality');
            Route::get('/pos', Settings\Pos::class)->name('.pos');
        });
    });
});

/*
|--------------------------------------------------------------------------
| Point of Sale (Module 6 replaces these with Livewire components)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'permission:use-pos'])->prefix('pos')->name('pos.')->group(function () {
    Route::get('/', Pos\Register::class)->name('sale');
    Route::get('/returns', Pos\Returns::class)->middleware('permission:process-refunds')->name('returns');
    Route::get('/receipt/{order}', function (\App\Models\Order $order) {
        abort_unless(auth()->user()->can('view', $order), 403);

        return view('pos.receipt-print', ['order' => $order->load(['items', 'payments.splits', 'location', 'createdBy'])]);
    })->name('receipt.print');
});
