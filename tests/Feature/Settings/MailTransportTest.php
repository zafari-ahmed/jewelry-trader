<?php

namespace Tests\Feature\Settings;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The mail transport can actually be built.
 *
 * Every receipt in the system goes through it, and it was broken in two
 * places at once, neither of which announced itself:
 *
 *  - config/mail.php had no `mailgun` mailer. Laravel stopped shipping one
 *    when the transport moved to its own package, so MAIL_MAILER=mailgun
 *    failed with "Mailer [mailgun] is not defined".
 *  - config/services.php had no `mailgun` credentials block, so the domain
 *    and key resolved to null.
 *
 * Both are the kind of fault that reads as "the customer never got a
 * receipt" rather than as an error, which is exactly how it was reported.
 */
class MailTransportTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_mailgun_mailer_is_defined(): void
    {
        $this->assertArrayHasKey(
            'mailgun',
            config('mail.mailers'),
            'MAIL_MAILER=mailgun would fail with "Mailer [mailgun] is not defined".',
        );
        $this->assertSame('mailgun', config('mail.mailers.mailgun.transport'));
    }

    public function test_the_mailgun_credentials_block_exists(): void
    {
        $this->assertIsArray(config('services.mailgun'));

        foreach (['domain', 'secret', 'endpoint'] as $key) {
            $this->assertArrayHasKey($key, config('services.mailgun'));
        }

        // US by default; an EU account overrides it in .env.
        $this->assertSame('api.mailgun.net', config('services.mailgun.endpoint'));
    }

    public function test_the_mailgun_transport_actually_builds(): void
    {
        config([
            'services.mailgun.domain' => 'mg.example.com',
            'services.mailgun.secret' => 'key-not-a-real-one',
        ]);

        $transport = app('mail.manager')->mailer('mailgun')->getSymfonyTransport();

        $this->assertStringContainsString('Mailgun', $transport::class);
    }

    /** SMTP stays available, since Mailgun offers both and some hosts block the API. */
    public function test_the_smtp_mailer_still_builds_too(): void
    {
        config([
            'mail.mailers.smtp.host' => 'smtp.mailgun.org',
            'mail.mailers.smtp.port' => 587,
            'mail.mailers.smtp.username' => 'postmaster@mg.example.com',
            'mail.mailers.smtp.password' => 'not-a-real-one',
        ]);

        $this->assertNotNull(app('mail.manager')->mailer('smtp')->getSymfonyTransport());
    }

    /**
     * The command is the thing somebody runs at two in the morning when no
     * receipt has arrived, so it must not itself fall over.
     */
    public function test_the_verify_command_runs_and_names_what_is_missing(): void
    {
        config([
            'mail.default' => 'mailgun',
            'services.mailgun.domain' => '',
            'services.mailgun.secret' => '',
            'mail.from.address' => 'no-reply@jewelrytrader.test',
        ]);

        $this->artisan('mail:verify')
            ->expectsOutputToContain('MAILGUN_DOMAIN')
            ->expectsOutputToContain('placeholder domain')
            ->assertFailed();
    }

    public function test_the_verify_command_passes_when_everything_is_set(): void
    {
        config([
            'mail.default' => 'mailgun',
            'services.mailgun.domain' => 'mg.example.com',
            'services.mailgun.secret' => 'key-not-a-real-one',
            'mail.from.address' => 'receipts@mg.example.com',
        ]);

        $this->artisan('mail:verify')->assertSuccessful();
    }

    /** A key pasted with a trailing newline is a real and invisible failure. */
    public function test_whitespace_around_a_key_is_pointed_out(): void
    {
        config([
            'mail.default' => 'mailgun',
            'services.mailgun.domain' => 'mg.example.com',
            'services.mailgun.secret' => "key-not-a-real-one\n",
            'mail.from.address' => 'receipts@mg.example.com',
        ]);

        $this->artisan('mail:verify')->expectsOutputToContain('whitespace');
    }
}
