<?php

namespace Tests\Feature\Pos;

use App\Livewire\Pos\Register;
use App\Models\InventoryStock;
use App\Models\Location;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Pricing;
use App\Models\Product;
use App\Models\User;
use App\Services\Payments\Tender;
use App\Services\Pos\Cart;
use App\Services\Pos\PosSaleService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Taking money for a piece that is in another shop.
 *
 * Found on the live system: a $7,409.40 cash sale, succeeded, sitting
 * against an order still reading `pending` a fortnight later. Three pieces
 * were rung up at the Michigan register; none of them was at Michigan.
 *
 * Two gates were asking different questions. The cart asked "is this in
 * stock anywhere", settlement asked "is this in stock at this register".
 * A piece in another branch passed the first and failed the second, by
 * which point the customer had paid.
 *
 * The damage ran four ways at once: the customer paid and the order read
 * unpaid, paid_at stayed null so it could never be returned, the stock
 * never flipped so the pieces were still listed for sale, and no commission
 * was calculated.
 *
 * The suite had a concurrency test guarding sold-once and it passed
 * throughout, because it only ever exercised the path where markPaid
 * succeeds.
 */
class SellingStockFromAnotherBranchTest extends TestCase
{
    use RefreshDatabase;

    private Location $here;

    private Location $otherBranch;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(SettingsSeeder::class);

        $this->here = Location::factory()->create(['name' => 'Michigan', 'tax_rate' => 0]);
        $this->otherBranch = Location::factory()->create(['name' => 'Greenwich', 'tax_rate' => 0]);

        $this->staff = User::factory()->create(['location_id' => $this->here->id]);
        $this->staff->assignRole('sales-staff');
        $this->staff->givePermissionTo('view-all-locations');
    }

    private function piece(Location $at, string $sku = 'EST-4003'): Product
    {
        $product = Product::factory()->create(['sku' => $sku, 'status' => 'listed']);

        Pricing::factory()->create(['product_id' => $product->id, 'retail_price_cents' => 100000]);

        InventoryStock::factory()->create([
            'product_id' => $product->id,
            'location_id' => $at->id,
            'status' => 'in_stock',
            'quantity' => 1,
        ]);

        return $product->fresh(['stock', 'currentPricing']);
    }

    private function cartAt(Location $location, Product $product): Cart
    {
        $cart = new Cart($location->id);
        $cart->addProduct($product);

        return $cart;
    }

    // ---- The cart gate -------------------------------------------------

    public function test_the_register_refuses_a_piece_held_in_another_branch(): void
    {
        $product = $this->piece($this->otherBranch);

        Livewire::actingAs($this->staff)->test(Register::class)
            ->call('addProduct', $product->id)
            ->assertSet('error', fn ($error) => $error !== null && str_contains($error, 'Greenwich'));
    }

    public function test_the_refusal_says_where_the_piece_actually_is(): void
    {
        $product = $this->piece($this->otherBranch);

        $component = Livewire::actingAs($this->staff)->test(Register::class)
            ->call('addProduct', $product->id);

        // A cashier needs to know what to do next, not merely that it failed.
        $this->assertStringContainsString('Transfer it', $component->get('error'));
    }

    public function test_a_piece_held_here_is_still_perfectly_sellable(): void
    {
        $product = $this->piece($this->here);

        Livewire::actingAs($this->staff)->test(Register::class)
            ->call('addProduct', $product->id)
            ->assertSet('error', null);
    }

    // ---- The settlement gate -------------------------------------------

    /** The exact live failure: money taken, order left pending. */
    public function test_no_money_is_taken_for_a_piece_that_cannot_be_settled(): void
    {
        $product = $this->piece($this->otherBranch);
        $cart = $this->cartAt($this->here, $product);

        try {
            app(PosSaleService::class)->complete(
                $cart,
                [Tender::cash(100000, 100000)],
                userId: $this->staff->id,
            );
            $this->fail('The sale completed for a piece that is in another branch.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Greenwich', $e->getMessage());
        }

        $this->assertSame(0, Payment::where('status', 'succeeded')->count(), 'Money was taken anyway.');
    }

    public function test_the_order_is_not_left_reading_pending_with_a_paid_customer(): void
    {
        $product = $this->piece($this->otherBranch);

        try {
            app(PosSaleService::class)->complete(
                $this->cartAt($this->here, $product),
                [Tender::cash(100000, 100000)],
                userId: $this->staff->id,
            );
        } catch (\RuntimeException) {
            // expected
        }

        $this->assertSame(
            0,
            Order::where('status', 'pending')->whereHas('payments', fn ($q) => $q->where('status', 'succeeded'))->count(),
        );
    }

    public function test_the_piece_does_not_quietly_become_sold(): void
    {
        $product = $this->piece($this->otherBranch);

        try {
            app(PosSaleService::class)->complete(
                $this->cartAt($this->here, $product),
                [Tender::cash(100000, 100000)],
                userId: $this->staff->id,
            );
        } catch (\RuntimeException) {
            // expected
        }

        $this->assertSame('in_stock', $product->stock()->first()->status);
    }

    public function test_a_sale_of_a_piece_held_here_still_completes_normally(): void
    {
        $product = $this->piece($this->here);

        $order = app(PosSaleService::class)->complete(
            $this->cartAt($this->here, $product),
            [Tender::cash(100000, 100000)],
            userId: $this->staff->id,
        );

        $this->assertSame('paid', $order->status);
        $this->assertNotNull($order->paid_at);
        $this->assertSame('sold', $product->stock()->first()->fresh()->status);
    }

    // ---- Finding what the old behaviour left behind ---------------------

    public function test_the_report_is_quiet_when_every_payment_belongs_to_a_completed_sale(): void
    {
        $this->piece($this->here);

        $this->artisan('orders:unsettled')
            ->expectsOutputToContain('No unsettled sales')
            ->assertSuccessful();
    }

    public function test_the_report_finds_money_taken_against_an_order_that_never_completed(): void
    {
        $product = $this->piece($this->otherBranch);

        // The state the live database was found in.
        $order = Order::factory()->create([
            'location_id' => $this->here->id,
            'status' => 'pending',
            'total_cents' => 740940,
        ]);

        \App\Models\OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'sku' => $product->sku,
            'description' => 'A piece in the wrong branch',
            'price_cents' => 740940,
            'quantity' => 1,
        ]);

        Payment::create([
            'order_id' => $order->id,
            'gateway' => 'cash',
            'gateway_transaction_id' => 'cash:'.\Illuminate\Support\Str::uuid(),
            'amount' => 740940,
            'currency' => 'USD',
            'status' => 'succeeded',
            'method' => 'cash',
        ]);

        $this->artisan('orders:unsettled')
            ->expectsOutputToContain($order->order_number)
            ->expectsOutputToContain('7,409.40')
            ->expectsOutputToContain('Greenwich')
            ->assertFailed();
    }
}
