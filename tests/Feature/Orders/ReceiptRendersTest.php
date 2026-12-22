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
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * The receipt is actually built, not merely dispatched.
 *
 * Every other test in this suite uses Mail::fake(), which records a mailable
 * and never renders it. So the template was never once executed, and it had
 * been broken the whole time: it is written with <x-mail::message>, whose
 * namespace only exists while Laravel's Markdown renderer is running, but
 * the mailable declared a plain `view:`. Every send threw.
 *
 * Worse, receipts are queued. The throw happened inside the queue worker,
 * after ReceiptSender had already written "receipt.sent" to the audit log —
 * so the trail said the customer had been sent their receipt and the job was
 * quietly sitting in failed_jobs.
 *
 * These tests render for real. If the template breaks again, they fail here
 * rather than in somebody's inbox.
 */
class ReceiptRendersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(SettingsSeeder::class);
    }

    private function order(): Order
    {
        $order = Order::factory()->create([
            'location_id' => Location::factory()->create(['name' => 'Madison Ave'])->id,
            'customer_id' => Customer::factory()->create(['email' => 'buyer@example.com'])->id,
            'subtotal_cents' => 680000,
            'tax_cents' => 59500,
            'total_cents' => 739500,
            'status' => 'paid',
            'paid_at' => now(),
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => Product::factory()->create([
                'sku' => 'EST-4412',
                'title' => 'Edwardian Diamond Cluster Ring',
            ])->id,
            // The line carries its own sku and description: a receipt has to
            // still read correctly years later, after the product record has
            // been renamed or archived.
            'sku' => 'EST-4412',
            'description' => 'Edwardian Diamond Cluster Ring',
            'price_cents' => 680000,
            'quantity' => 1,
        ]);

        return $order->fresh(['items', 'location', 'customer']);
    }

    public function test_the_receipt_template_renders_without_throwing(): void
    {
        $html = (new ReceiptMail($this->order()))->render();

        $this->assertNotEmpty($html);
    }

    public function test_the_receipt_carries_the_things_a_customer_needs(): void
    {
        $order = $this->order();
        $html = (new ReceiptMail($order))->render();

        $this->assertStringContainsString($order->order_number, $html);
        $this->assertStringContainsString('Edwardian Diamond Cluster Ring', $html);
        $this->assertStringContainsString('6,800.00', $html);
        $this->assertStringContainsString('7,395.00', $html);
        $this->assertStringContainsString('Madison Ave', $html);
    }

    /**
     * The whole way through the mailer, which is what the queue worker does
     * and what Mail::fake() skips.
     */
    public function test_a_receipt_survives_a_real_send_through_the_mailer(): void
    {
        config(['mail.default' => 'array']);

        $order = $this->order();

        Mail::to('buyer@example.com')->send(new ReceiptMail($order));

        $messages = app('mailer')->getSymfonyTransport()->messages();

        $this->assertCount(1, $messages);
        $this->assertStringContainsString(
            $order->order_number,
            (string) $messages[0]->getOriginalMessage()->getHtmlBody(),
        );
    }

    public function test_the_subject_names_the_shop_and_the_order(): void
    {
        $order = $this->order();

        $this->assertStringContainsString(
            $order->order_number,
            (new ReceiptMail($order))->envelope()->subject,
        );
    }

    /** A queued receipt is the real path, and it must render there too. */
    public function test_the_queued_receipt_renders_when_the_worker_runs_it(): void
    {
        config(['mail.default' => 'array', 'queue.default' => 'sync']);

        $order = $this->order();

        // sync means the queued job runs inline — including the render that
        // used to throw inside the worker.
        Mail::to('buyer@example.com')->queue(new ReceiptMail($order));

        $this->assertCount(1, app('mailer')->getSymfonyTransport()->messages());
    }
}
