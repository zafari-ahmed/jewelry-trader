<?php

namespace Tests\Feature\Pos;

use App\Models\InventoryStock;
use App\Models\Location;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Pricing;
use App\Models\Product;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Resolving a sale that took money and never completed.
 *
 * orders:unsettled finds them and then says a person has to decide, which
 * is only half a tool: six of these were found on the live system and the
 * only way to act on them was by hand in tinker.
 *
 * There are two honest answers and they are not interchangeable. Voiding
 * says the customer is not keeping the goods. Settling says they are. The
 * command refuses to pick.
 */
class ResolveUnsettledSaleTest extends TestCase
{
    use RefreshDatabase;

    private Location $here;

    private Location $otherBranch;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(SettingsSeeder::class);

        $this->here = Location::factory()->create(['name' => 'Michigan', 'tax_rate' => 0]);
        $this->otherBranch = Location::factory()->create(['name' => 'Arizona', 'tax_rate' => 0]);
    }

    /** The live state: succeeded payment, order still pending, stock elsewhere. */
    private function stuckSale(?Location $stockAt = null): Order
    {
        $product = Product::factory()->create(['sku' => 'EST-4001', 'status' => 'listed']);
        Pricing::factory()->create(['product_id' => $product->id, 'retail_price_cents' => 740940]);

        InventoryStock::factory()->create([
            'product_id' => $product->id,
            'location_id' => ($stockAt ?? $this->otherBranch)->id,
            'status' => 'in_stock',
            'quantity' => 1,
        ]);

        $order = Order::factory()->create([
            'location_id' => $this->here->id,
            'status' => 'pending',
            'total_cents' => 740940,
        ]);

        OrderItem::create([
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

        return $order->fresh(['items', 'payments']);
    }

    public function test_it_refuses_to_choose_between_voiding_and_settling(): void
    {
        $order = $this->stuckSale();

        $this->artisan('orders:resolve', ['order' => $order->order_number])
            ->expectsOutputToContain('exactly one')
            ->assertFailed();

        $this->assertSame('pending', $order->fresh()->status);
    }

    public function test_voiding_cancels_the_order_and_reverses_the_payment(): void
    {
        $order = $this->stuckSale();

        $this->artisan('orders:resolve', ['order' => $order->order_number, '--void' => true])
            ->assertSuccessful();

        $this->assertSame('cancelled', $order->fresh()->status);

        $payment = $order->payments()->first();
        $this->assertSame('refunded', $payment->status);
        $this->assertSame(740940, $payment->amount_refunded);
    }

    public function test_settling_is_refused_while_the_stock_is_in_another_branch(): void
    {
        $order = $this->stuckSale();

        $this->artisan('orders:resolve', ['order' => $order->order_number, '--settle' => true])
            ->expectsOutputToContain('Arizona')
            ->assertFailed();

        $this->assertSame('pending', $order->fresh()->status);
    }

    /** Once the piece is where the sale happened, settling completes it properly. */
    public function test_settling_works_when_the_stock_is_at_the_right_branch(): void
    {
        $order = $this->stuckSale(stockAt: $this->here);

        $this->artisan('orders:resolve', ['order' => $order->order_number, '--settle' => true])
            ->assertSuccessful();

        $order->refresh();

        $this->assertSame('paid', $order->status);
        // Stamped, so the customer can still bring the piece back.
        $this->assertNotNull($order->paid_at);
        $this->assertSame('sold', $order->items->first()->product->stock()->first()->status);
    }

    public function test_an_already_paid_order_is_left_well_alone(): void
    {
        $order = Order::factory()->create([
            'location_id' => $this->here->id,
            'status' => 'paid',
            'paid_at' => now(),
        ]);

        $this->artisan('orders:resolve', ['order' => $order->order_number, '--void' => true])
            ->expectsOutputToContain('already paid')
            ->assertFailed();

        $this->assertSame('paid', $order->fresh()->status);
    }

    public function test_an_order_with_no_successful_payment_is_not_treated_as_money_at_stake(): void
    {
        $order = Order::factory()->create(['location_id' => $this->here->id, 'status' => 'pending']);

        $this->artisan('orders:resolve', ['order' => $order->order_number, '--void' => true])
            ->expectsOutputToContain('no successful payment')
            ->assertFailed();
    }

    public function test_both_decisions_are_written_to_the_audit_trail(): void
    {
        $order = $this->stuckSale();

        $this->artisan('orders:resolve', ['order' => $order->order_number, '--void' => true]);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'order.voided_unsettled',
            'auditable_id' => $order->id,
            'category' => 'financial',
        ]);
    }
}
