<?php

namespace Tests\Feature\Orders;

use App\Mail\ReceiptMail;
use App\Models\Customer;
use App\Models\Location;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * A settled order with no paid_at.
 *
 * Spotted in the first real receipt to reach an inbox, which read "Your
 * receipt from Jewelry Trader — Michigan, ." — a dangling comma where the
 * date should have been.
 *
 * The cosmetic part was the smaller half. isWithinReturnWindow() reads
 * paid_at and treats a null one as outside the window for ever, so those
 * orders could never be returned or exchanged however recent they were.
 */
class PaidAtBackfillTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(SettingsSeeder::class);
    }

    private function settledOrderWithoutPaidAt(): Order
    {
        $order = Order::factory()->create([
            'location_id' => Location::factory()->create(['name' => 'Madison Ave'])->id,
            'customer_id' => Customer::factory()->create()->id,
            'status' => 'paid',
            'paid_at' => now(),
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => Product::factory()->create()->id,
            'sku' => 'EST-4412',
            'description' => 'Edwardian Diamond Cluster Ring',
            'price_cents' => 680000,
            'quantity' => 1,
        ]);

        // paid_at is not fillable to null through update(), so this writes
        // the state the live database was actually found in.
        DB::table('orders')->where('id', $order->id)->update(['paid_at' => null]);

        return $order->fresh(['items', 'location']);
    }

    public function test_such_an_order_cannot_be_returned_which_is_the_real_damage(): void
    {
        $this->assertFalse($this->settledOrderWithoutPaidAt()->isWithinReturnWindow());
    }

    public function test_the_receipt_does_not_print_a_dangling_comma(): void
    {
        $order = $this->settledOrderWithoutPaidAt();

        $text = strip_tags((new ReceiptMail($order))->render());

        $this->assertStringNotContainsString(', .', $text);
        $this->assertStringContainsString('Madison Ave', $text);
    }

    /** With no date at all, the sentence still has to end properly. */
    public function test_a_receipt_with_neither_place_nor_date_still_reads(): void
    {
        $order = $this->settledOrderWithoutPaidAt();
        $order->setRelation('location', null);
        $order->created_at = null;

        $text = strip_tags((new ReceiptMail($order))->render());

        $this->assertStringNotContainsString('— .', $text);
        $this->assertStringNotContainsString(', .', $text);
    }

    public function test_the_command_reports_without_changing_anything(): void
    {
        $order = $this->settledOrderWithoutPaidAt();

        $this->artisan('orders:backfill-paid-at')
            ->expectsOutputToContain($order->order_number)
            ->assertSuccessful();

        $this->assertNull($order->fresh()->paid_at);
    }

    public function test_fix_repairs_it_and_the_order_becomes_returnable(): void
    {
        $order = $this->settledOrderWithoutPaidAt();

        $this->artisan('orders:backfill-paid-at', ['--fix' => true])->assertSuccessful();

        $this->assertNotNull($order->fresh()->paid_at);
        $this->assertTrue($order->fresh()->isWithinReturnWindow());
    }

    /** Changing a financial record leaves a trail, repair or not. */
    public function test_the_repair_is_audited(): void
    {
        $order = $this->settledOrderWithoutPaidAt();

        $this->artisan('orders:backfill-paid-at', ['--fix' => true]);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'order.paid_at_backfilled',
            'auditable_id' => $order->id,
            'category' => 'financial',
        ]);
    }

    public function test_an_order_that_is_already_correct_is_left_alone(): void
    {
        $order = Order::factory()->create([
            'location_id' => Location::factory()->create()->id,
            'status' => 'paid',
            'paid_at' => now()->subDays(3),
        ]);

        $before = $order->paid_at;

        $this->artisan('orders:backfill-paid-at', ['--fix' => true])->assertSuccessful();

        $this->assertEquals($before->toDateTimeString(), $order->fresh()->paid_at->toDateTimeString());
    }
}
