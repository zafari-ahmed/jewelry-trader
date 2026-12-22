<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Models\Payment;
use Illuminate\Console\Command;

/**
 * Money taken, sale never completed.
 *
 * A succeeded payment against an order that is not paid. Found on the live
 * system as a $7,409.40 cash sale sitting on a `pending` order for a
 * fortnight, with nothing anywhere announcing it.
 *
 * It mattered in four directions at once, which is what makes this worth a
 * command of its own rather than a query somebody remembers to run:
 *
 *  - The customer paid and the order reads unpaid.
 *  - `paid_at` is null, so the piece can never be returned or exchanged.
 *  - Inventory never flipped, so the pieces are *still listed for sale* and
 *    can be sold a second time.
 *  - No commission was calculated, so the salesperson was not paid for it.
 *
 * The cause is fixed — the register now refuses to cart a piece that is not
 * at the register's own location, and nothing is charged before every line
 * is checked. This finds whatever the old behaviour already left behind, and
 * stands as a routine check afterwards.
 *
 * It reports only. Settling one of these means deciding whether the customer
 * keeps the goods or gets their money back, which is a person's judgement
 * and not a flag on a command.
 */
class FindUnsettledSales extends Command
{
    protected $signature = 'orders:unsettled';

    protected $description = 'Find orders that took a successful payment but were never marked paid';

    public function handle(): int
    {
        $payments = Payment::query()
            ->where('status', 'succeeded')
            ->whereHas('order', fn ($q) => $q->whereNotIn('status', ['paid', 'fulfilled', 'refunded', 'partially_refunded']))
            ->with(['order.items.product.stock.location', 'order.location'])
            ->orderBy('created_at')
            ->get();

        if ($payments->isEmpty()) {
            $this->info('No unsettled sales. Every successful payment belongs to a completed order.');

            return self::SUCCESS;
        }

        $total = $payments->sum('amount');

        $this->error(
            $payments->count().' '.str('sale')->plural($payments->count())
            .' took money and never completed — '.$this->money($total).' in total.'
        );
        $this->newLine();

        foreach ($payments as $payment) {
            $order = $payment->order;

            $this->line("<options=bold>{$order->order_number}</> · {$this->money($payment->amount)} · "
                ."{$payment->method} · taken {$payment->created_at?->format('j M Y, g:ia')}");
            $this->line("  Order status: <comment>{$order->status}</comment> · register: ".($order->location?->name ?? 'unknown'));

            foreach ($order->items as $item) {
                $this->line('  '.$this->describeLine($item, $order));
            }

            $this->newLine();
        }

        $this->line('Each of these needs a decision rather than a command: either complete the sale');
        $this->line('(move the stock to the right branch, then mark it paid) or refund the customer.');
        $this->line('Until then the pieces remain on sale and can be sold a second time.');

        return self::FAILURE;
    }

    private function describeLine($item, Order $order): string
    {
        // A line with no product_id was typed in by hand at the till and
        // never referred to a record, so it is not a missing one. Saying
        // "product record gone" for both made six test sales look like a
        // database full of holes.
        if ($item->product_id === null) {
            $label = $item->description ?: 'untitled';

            return "{$label}: typed in by hand, no stock record — nothing to settle";
        }

        $product = $item->product;

        if (! $product) {
            return ($item->sku ?: "product #{$item->product_id}").': <fg=red>the product record has been deleted</>';
        }

        if ($product->isAvailableForSale($order->location_id)) {
            return "{$item->sku}: available here — this one can be settled";
        }

        $elsewhere = $product->availableLocationNames();

        return $elsewhere === ''
            ? "{$item->sku}: <fg=red>not available anywhere</>"
            : "{$item->sku}: <fg=red>not at this branch</> — in stock at {$elsewhere}";
    }

    private function money(int $cents): string
    {
        return '$'.number_format($cents / 100, 2);
    }
}
