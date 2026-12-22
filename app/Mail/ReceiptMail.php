<?php

namespace App\Mail;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ReceiptMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Order $order) {}

    public function envelope(): Envelope
    {
        $company = \App\Models\Setting::get('general.company_name', 'Jewelry Trader');

        return new Envelope(subject: "{$company} · receipt for {$this->order->order_number}");
    }

    /**
     * markdown, not view.
     *
     * The template is built from <x-mail::message> and <x-mail::table>,
     * which live in the `mail` view namespace. That namespace is registered
     * by Laravel's Markdown renderer at the moment it renders, and by
     * nothing else — so declaring this as a plain `view:` threw
     * "No hint path defined for [mail]" on every single send.
     *
     * It was invisible for two reasons. Mail::fake() records a mailable
     * without rendering it, so the tests never touched the template; and
     * receipts are queued, so the throw happened inside the queue worker
     * long after the audit trail had already recorded the receipt as sent.
     */
    public function content(): Content
    {
        return new Content(markdown: 'mail.receipt', with: ['order' => $this->order]);
    }
}
