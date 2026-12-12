<?php

namespace Tests\Feature\Settings;

use App\Models\Setting;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The shop's clock.
 *
 * `general.timezone` was defined in Module 1 and read by absolutely nothing,
 * so every date in the system rendered in UTC: a sale rung up at four in the
 * afternoon in California landed on the next day's figures. Reported from the
 * shop as simply "please change the time to Pacific".
 *
 * The shop's clock is the right one here rather than UTC, because nearly
 * everything this system reports is bounded by a business day — the takings,
 * the commission periods, the return window.
 */
class BusinessTimezoneTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(SettingsSeeder::class);
    }

    /** Re-run the provider's boot the way a fresh request would. */
    private function boot(): void
    {
        (new \App\Providers\AppServiceProvider($this->app))->boot();
    }

    public function test_the_application_runs_on_the_configured_timezone(): void
    {
        Setting::set('general.timezone', 'America/Los_Angeles');
        $this->boot();

        $this->assertSame('America/Los_Angeles', config('app.timezone'));
        $this->assertSame('America/Los_Angeles', date_default_timezone_get());
    }

    public function test_changing_the_setting_moves_the_clock(): void
    {
        Setting::set('general.timezone', 'America/New_York');
        $this->boot();

        $this->assertSame('America/New_York', config('app.timezone'));
    }

    /** A typo in a settings field must not take the application down. */
    public function test_a_nonsense_timezone_is_ignored_rather_than_fatal(): void
    {
        Setting::set('general.timezone', 'Mars/Olympus_Mons');

        $before = config('app.timezone');
        $this->boot();

        $this->assertSame($before, config('app.timezone'));
    }

    public function test_an_empty_setting_leaves_the_clock_alone(): void
    {
        Setting::set('general.timezone', '');

        $before = config('app.timezone');
        $this->boot();

        $this->assertSame($before, config('app.timezone'));
    }
}
