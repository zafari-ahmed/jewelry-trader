<?php

namespace App\Services\Orders;

use App\Mail\ReceiptMail;
use App\Models\AuditLog;
use App\Models\Order;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * One way to send a receipt, for every channel that produces a sale.
 *
 * It exists because there were two, and then there was one. The register
 * emailed a receipt inline; the web checkout never sent anything at all, so
 * every online customer completed a purchase and heard nothing. The gap was
 * invisible from the code because each surface finished its own sale its own
 * way.
 *
 * Two rules, both learned the hard way:
 *
 *  - The sale is already done. A receipt that cannot be sent is a nuisance;
 *    an exception thrown after the card has been charged is a disaster. Every
 *    failure here is caught, recorded, and swallowed.
 *  - It is queued. Mail servers are slow and sometimes absent, and nobody at
 *    a counter should wait on one to hand over a bag.
 */
class ReceiptSender
{
    /**
     * Send the receipt for a paid order.
     *
     * @return bool whether it was handed to the mailer — not whether it
     *              arrived, which no one here can know
     */
    public function send(Order $order): bool
    {
        $email = $order->customer?->email;

        if (! $email) {
            return false;
        }

        try {
            Mail::to($email)->queue(new ReceiptMail($order));
        } catch (\Throwable $e) {
            // The money is taken and the piece is sold. Losing the receipt
            // must not undo either, so this is recorded and not re-thrown.
            Log::error('Receipt could not be queued', [
                'order' => $order->order_number,
                'error' => $e->getMessage(),
            ]);

            $this->record($order, 'receipt.failed', ['error' => $e->getMessage()]);

            return false;
        }

        $this->record($order, 'receipt.sent', ['to' => $email]);

        return true;
    }

    /**
     * Whether a receipt can be sent at all.
     *
     * Used by the register to explain itself before anyone presses the
     * button, rather than after.
     */
    public function canSend(Order $order): bool
    {
        return filled($order->customer?->email);
    }

    /** @param array<string, mixed> $values */
    private function record(Order $order, string $action, array $values): void
    {
        try {
            AuditLog::create([
                'user_id' => auth()->id(),
                'action' => $action,
                // It hangs off an order, so it keeps the order's retention.
                'category' => 'financial',
                'auditable_type' => Order::class,
                'auditable_id' => $order->id,
                'new_values' => $values,
                'ip_address' => request()->ip(),
                'user_agent' => substr((string) request()->userAgent(), 0, 255),
            ]);
        } catch (\Throwable) {
            // Bookkeeping never breaks a sale either.
        }
    }
}
