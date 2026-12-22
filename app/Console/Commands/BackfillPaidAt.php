<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\Order;
use Illuminate\Console\Command;

/**
 * Finds paid orders with no paid_at, and optionally gives them one.
 *
 * This is not cosmetic. `Order::isWithinReturnWindow()` reads paid_at, and a
 * null one is treated as outside the window for ever — so a paid order
 * missing it can never be returned or exchanged, no matter how recent. It
 * also leaves the date off the customer's receipt.
 *
 * Found when the first real receipt arrived reading "Michigan, ." with a
 * dangling comma where the date should have been.
 *
 * The replacement comes from the payment that settled the order where there
 * is one, because that is the actual moment of sale and the moment the
 * return window should run from. Only where there is no payment does it fall
 * back to when the order was raised.
 *
 * Reports by default and changes nothing without --fix.
 */
class BackfillPaidAt extends Command
{
    protected $signature = 'orders:backfill-paid-at {--fix : Write the repaired timestamps}';

    protected $description = 'Report (and with --fix, repair) paid orders that have no paid_at';

    public function handle(): int
    {
        $orders = Order::query()
            ->whereIn('status', ['paid', 'fulfilled', 'refunded', 'partially_refunded'])
            ->whereNull('paid_at')
            ->with('payments')
            ->orderBy('id')
            ->get();

        if ($orders->isEmpty()) {
            $this->info('Every settled order has a paid_at. Nothing to do.');

            return self::SUCCESS;
        }

        $this->warn("{$orders->count()} settled ".str('order')->plural($orders->count()).' with no paid_at.');
        $this->line('These cannot be returned or exchanged, and their receipts carry no date.');
        $this->newLine();

        $rows = [];

        foreach ($orders as $order) {
            [$when, $source] = $this->timestampFor($order);

            $rows[] = [
                $order->order_number,
                $order->status,
                $when?->format('Y-m-d H:i') ?? '—',
                $source,
            ];
        }

        $this->table(['Order', 'Status', 'Would become', 'Taken from'], $rows);

        if (! $this->option('fix')) {
            $this->newLine();
            $this->line('Nothing changed. Re-run with <info>--fix</info> to write these.');

            return self::SUCCESS;
        }

        $repaired = 0;

        foreach ($orders as $order) {
            [$when, $source] = $this->timestampFor($order);

            if (! $when) {
                continue;
            }

            $order->update(['paid_at' => $when]);
            $this->record($order, $when->toDateTimeString(), $source);
            $repaired++;
        }

        $this->info("Repaired {$repaired} ".str('order')->plural($repaired).'.');

        return self::SUCCESS;
    }

    /** @return array{0: \Illuminate\Support\Carbon|null, 1: string} */
    private function timestampFor(Order $order): array
    {
        $payment = $order->payments
            ->whereNotNull('created_at')
            ->sortBy('created_at')
            ->first();

        return $payment
            ? [$payment->created_at, 'payment']
            : [$order->created_at, 'order created_at'];
    }

    /**
     * Changing a financial record leaves a trail, even when the change is a
     * repair and especially when it moves a return window.
     */
    private function record(Order $order, string $when, string $source): void
    {
        AuditLog::create([
            'user_id' => null,
            'action' => 'order.paid_at_backfilled',
            'category' => 'financial',
            'auditable_type' => Order::class,
            'auditable_id' => $order->id,
            'old_values' => ['paid_at' => null],
            'new_values' => ['paid_at' => $when, 'derived_from' => $source],
            'ip_address' => null,
            'user_agent' => 'console: orders:backfill-paid-at',
        ]);
    }
}
