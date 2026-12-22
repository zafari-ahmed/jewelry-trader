<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\Order;
use App\Services\Orders\OrderService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * The other half of orders:unsettled.
 *
 * That command finds sales where money was taken and the order never
 * completed, and then says a person has to decide. This is how the decision
 * is carried out, because telling somebody there is a problem and leaving
 * them to fix it by hand in tinker is only half a tool.
 *
 * There are exactly two honest answers and they are not interchangeable:
 *
 *   --void    the customer is not keeping the goods. The order is
 *             cancelled and the payment reversed.
 *   --settle  the customer has the goods. The sale is completed properly,
 *             which flips the stock, stamps paid_at so the piece can still
 *             be returned, and calculates the commission that was missed.
 *
 * Settling needs the stock to actually be at the register that made the
 * sale, because that is the condition that failed in the first place. The
 * command refuses rather than guessing, and says which branch holds it.
 */
class ResolveUnsettledSale extends Command
{
    protected $signature = 'orders:resolve
        {order : The order number, e.g. ORD-2026-000007}
        {--void : Cancel the order and reverse the payment}
        {--settle : Complete the sale, flipping stock and calculating commission}';

    protected $description = 'Void or settle a sale that took money and never completed';

    public function handle(OrderService $orders): int
    {
        if ($this->option('void') === $this->option('settle')) {
            $this->error('Choose exactly one of --void or --settle.');
            $this->line('They are different decisions about a real transaction and the system should not pick.');

            return self::FAILURE;
        }

        $order = Order::with(['items.product.stock.location', 'payments', 'customer', 'location'])
            ->where('order_number', $this->argument('order'))
            ->first();

        if (! $order) {
            $this->error("No order numbered {$this->argument('order')}.");

            return self::FAILURE;
        }

        if (in_array($order->status, ['paid', 'fulfilled'], true)) {
            $this->error("{$order->order_number} is already {$order->status}. Nothing to resolve.");

            return self::FAILURE;
        }

        $succeeded = $order->payments->where('status', 'succeeded');

        if ($succeeded->isEmpty()) {
            $this->error("{$order->order_number} has no successful payment, so no money is at stake.");
            $this->line('An order left pending with nothing paid can simply be ignored.');

            return self::FAILURE;
        }

        $this->describe($order, $succeeded->sum('amount'));

        return $this->option('void')
            ? $this->void($order, $succeeded)
            : $this->settle($order, $orders, $succeeded);
    }

    private function describe(Order $order, int $amount): void
    {
        $customer = $order->customer;

        $this->line("<options=bold>{$order->order_number}</> · ".$this->money($amount)
            .' · '.($customer ? $customer->name.' <'.($customer->email ?: 'no email').'>' : 'walk-in')
            .' · '.($order->location?->name ?? 'unknown register'));
    }

    private function void(Order $order, $payments): int
    {
        DB::transaction(function () use ($order, $payments) {
            foreach ($payments as $payment) {
                $payment->update([
                    'status' => 'refunded',
                    'amount_refunded' => $payment->amount,
                ]);
            }

            $order->update(['status' => 'cancelled']);

            $this->audit($order, 'order.voided_unsettled', [
                'reversed_cents' => $payments->sum('amount'),
            ]);
        });

        $this->info("Voided. {$order->order_number} is cancelled and "
            .$this->money($payments->sum('amount')).' is recorded as returned.');
        $this->line('No stock moved, because none was ever taken off the shelf for this sale.');

        return self::SUCCESS;
    }

    private function settle(Order $order, OrderService $orders, $payments): int
    {
        // The same condition that failed originally, checked before trying
        // again rather than discovering it halfway through.
        $blocked = [];

        foreach ($order->items()->whereNotNull('product_id')->with('product.stock.location')->get() as $item) {
            $product = $item->product;

            if (! $product || $product->isAvailableForSale($order->location_id)) {
                continue;
            }

            $where = $product->availableLocationNames();
            $blocked[] = "  {$item->sku}: ".($where === '' ? 'not available anywhere' : "still at {$where}");
        }

        if ($blocked !== []) {
            $this->error('Cannot settle yet — these are not at the register that made the sale:');
            $this->line(implode(PHP_EOL, $blocked));
            $this->newLine();
            $this->line('Transfer them to '.($order->location?->name ?? 'that branch').' first, then run this again.');

            return self::FAILURE;
        }

        try {
            $orders->markPaid($order, $payments->first());
        } catch (\Throwable $e) {
            $this->error('Still could not settle: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->audit($order, 'order.settled_retrospectively', [
            'amount_cents' => $payments->sum('amount'),
        ]);

        $this->info("Settled. {$order->order_number} is paid, the stock is marked sold, "
            .'and commission has been queued.');
        $this->line('Make sure the queue worker runs, or the commission will sit waiting.');

        return self::SUCCESS;
    }

    /** @param array<string, mixed> $values */
    private function audit(Order $order, string $action, array $values): void
    {
        AuditLog::create([
            'user_id' => null,
            'action' => $action,
            'category' => 'financial',
            'auditable_type' => Order::class,
            'auditable_id' => $order->id,
            'new_values' => $values + ['by' => 'console'],
            'ip_address' => null,
            'user_agent' => 'console: orders:resolve',
        ]);
    }

    private function money(int $cents): string
    {
        return '$'.number_format($cents / 100, 2);
    }
}
