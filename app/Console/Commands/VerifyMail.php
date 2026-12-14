<?php

namespace App\Console\Commands;

use App\Mail\ReceiptMail;
use App\Models\Order;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

/**
 * Proves a receipt can actually leave the building.
 *
 * "No receipt arrived" has four quite different causes and they look
 * identical from the shop floor: the transport is misconfigured, the from
 * address is not on a verified domain, the queue worker is not running, or
 * the provider accepted the message and then refused to deliver it.
 *
 * This walks the first three in order and says which one is wrong. The
 * fourth is only answerable in the provider's own logs, and the command says
 * so rather than pretending otherwise.
 *
 * It never prints a secret. It reports whether a value is present and how
 * long it is, which is enough to tell "empty" from "pasted with a trailing
 * newline" without putting a key in a terminal history.
 */
class VerifyMail extends Command
{
    protected $signature = 'mail:verify
        {--to= : Send a real test message to this address}
        {--receipt= : Send the receipt for this order number instead of a plain message}
        {--drain : Run the queue once afterwards, so a queued message is actually sent}';

    protected $description = 'Check the mail configuration and, with --to, send a real test message';

    public function handle(): int
    {
        $failures = 0;

        $failures += $this->checkTransport();
        $failures += $this->checkFromAddress();
        $failures += $this->checkQueue();

        if ($to = $this->option('to')) {
            $failures += $this->sendTest($to);
        } else {
            $this->newLine();
            $this->line('No message sent. Add <info>--to=you@example.com</info> to send one for real.');
        }

        $this->newLine();

        if ($failures > 0) {
            $this->error("{$failures} ".str('problem')->plural($failures).' found.');

            return self::FAILURE;
        }

        $this->info('Mail configuration looks right.');

        if ($to) {
            $this->line('If nothing arrives, the message left here and the answer is in your provider’s logs.');
        }

        return self::SUCCESS;
    }

    private function checkTransport(): int
    {
        $mailer = (string) config('mail.default');
        $this->line("Mailer: <info>{$mailer}</info>");

        return match ($mailer) {
            'mailgun' => $this->checkMailgun(),
            'smtp' => $this->checkSmtp(),
            'log' => $this->warnOnly('Mail is going to the log file, not to anybody. Set MAIL_MAILER.'),
            'array', 'null' => $this->problem('MAIL_MAILER discards everything. Nothing will ever be delivered.'),
            default => $this->ok("Transport {$mailer} configured"),
        };
    }

    private function checkMailgun(): int
    {
        $failures = 0;

        foreach (['domain' => 'MAILGUN_DOMAIN', 'secret' => 'MAILGUN_SECRET'] as $key => $env) {
            $value = (string) config("services.mailgun.{$key}");
            $failures += $this->report(
                "{$env} present",
                $value !== '',
                $value === '' ? 'empty — mail will fail silently' : $this->describe($value),
            );
        }

        $endpoint = (string) config('services.mailgun.endpoint');
        $this->line("  MAILGUN_ENDPOINT: <info>{$endpoint}</info>".
            ($endpoint === 'api.mailgun.net' ? ' (US — EU accounts need api.eu.mailgun.net)' : ''));

        return $failures;
    }

    private function checkSmtp(): int
    {
        $failures = 0;

        foreach (['host' => 'MAIL_HOST', 'username' => 'MAIL_USERNAME', 'password' => 'MAIL_PASSWORD'] as $key => $env) {
            $value = (string) config("mail.mailers.smtp.{$key}");
            $failures += $this->report("{$env} present", $value !== '', $value === '' ? 'empty' : $this->describe($value));
        }

        $this->line('  Port: <info>'.config('mail.mailers.smtp.port').'</info>');

        return $failures;
    }

    /**
     * A from address on an unverified domain is the quiet one: the provider
     * accepts the call, then drops or spam-folders every message.
     */
    private function checkFromAddress(): int
    {
        $from = (string) config('mail.from.address');
        $domain = str_contains($from, '@') ? substr(strrchr($from, '@'), 1) : '';

        $failures = $this->report('MAIL_FROM_ADDRESS set', $from !== '', $from ?: 'empty');

        if ($domain === '') {
            return $failures;
        }

        $placeholder = preg_match('/\.(test|local|example|invalid)$/i', $domain) === 1;

        $failures += $this->report(
            'From address is on a real domain',
            ! $placeholder,
            $placeholder
                ? "{$from} — a placeholder domain. Mailgun will refuse or spam-folder this."
                : $from,
        );

        if (config('mail.default') === 'mailgun' && ($mg = (string) config('services.mailgun.domain')) !== '') {
            $failures += $this->report(
                'From domain matches the Mailgun domain',
                str_ends_with($domain, $mg) || str_ends_with($mg, $domain),
                "from {$domain} · mailgun {$mg}",
            );
        }

        return $failures;
    }

    /**
     * Receipts are queued, so a correct mail setup still delivers nothing if
     * nothing is draining the queue. On shared hosting that is a cron entry,
     * and a missing one looks exactly like broken mail.
     */
    private function checkQueue(): int
    {
        $connection = (string) config('queue.default');
        $this->line("Queue: <info>{$connection}</info>");

        if ($connection === 'sync') {
            return $this->warnOnly('Queue is sync: receipts send inline, so a slow mail server will hold up the counter.');
        }

        $pending = $connection === 'database'
            ? (int) \Illuminate\Support\Facades\DB::table(config('queue.connections.database.table', 'jobs'))->count()
            : null;

        if ($pending === null) {
            return 0;
        }

        $this->line("  Jobs waiting: <info>{$pending}</info>");

        if ($pending > 20) {
            return $this->warnOnly("{$pending} jobs are queued. If this number never falls, the queue worker cron is not running.");
        }

        return 0;
    }

    private function sendTest(string $to): int
    {
        $order = $this->option('receipt')
            ? Order::where('order_number', $this->option('receipt'))->first()
            : null;

        if ($this->option('receipt') && ! $order) {
            return $this->problem("No order found with number {$this->option('receipt')}.");
        }

        $this->newLine();
        $this->line("Sending to <info>{$to}</info>…");

        try {
            // Sent rather than queued: this command is here to answer
            // "does mail work", and a queued message answers a different
            // question. --drain covers the queue separately.
            if ($order) {
                Mail::to($to)->send(new ReceiptMail($order->load(['items', 'payments.splits', 'location'])));
            } else {
                Mail::raw(
                    "This is a test from Jewelry Trader.\n\nIf you are reading it, receipts will reach your customers.",
                    fn ($message) => $message->to($to)->subject('Jewelry Trader · mail test'),
                );
            }
        } catch (\Throwable $e) {
            return $this->problem('Send failed: '.$e->getMessage());
        }

        $this->report('Message handed to the transport', true, 'no exception raised');

        if ($this->option('drain')) {
            $this->line('Draining the queue once…');
            $this->call('queue:work', ['--stop-when-empty' => true, '--max-time' => 55]);
        }

        return 0;
    }

    /** Enough to tell empty from mistyped, without printing the value. */
    private function describe(string $value): string
    {
        return strlen($value).' characters'.(trim($value) === $value ? '' : ' — WARNING: leading or trailing whitespace');
    }

    private function report(string $label, bool $passed, ?string $detail = null): int
    {
        $this->line(sprintf(
            '  %s %s%s',
            $passed ? '<info>✓</info>' : '<fg=red>✗</>',
            $label,
            $detail ? " <fg=gray>· {$detail}</>" : '',
        ));

        return $passed ? 0 : 1;
    }

    private function problem(string $message): int
    {
        $this->line("  <fg=red>✗</> {$message}");

        return 1;
    }

    private function warnOnly(string $message): int
    {
        $this->line("  <comment>!</comment> {$message}");

        return 0;
    }
}
