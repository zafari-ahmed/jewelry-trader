<?php

namespace Tests\Feature\Pricing;

use App\Models\MetalRateFetch;
use App\Models\MetalRateProvider as ProviderRow;
use App\Models\Setting;
use App\Services\Pricing\Contracts\MetalRateProvider;
use App\Services\Pricing\Rates\SettingsMetalRates;
use Database\Seeders\MetalRateProviderSeeder;
use Database\Seeders\OpeningRateTableSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Reading a real feed, in the dialect it actually speaks.
 *
 * The seam was built generic and never pointed at a live provider. These
 * tests use the payload shape a provider documents, so the gaps between
 * "configurable" and "configured correctly" are caught here rather than by
 * someone pricing a gold ring at four thousandths of a cent.
 */
class MetalFeedDialectTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(SettingsSeeder::class);
        $this->seed(OpeningRateTableSeeder::class);
        $this->seed(MetalRateProviderSeeder::class);
        Cache::flush();

        Setting::set('pricing.layer.live_rates_enabled', true);
        Setting::set('pricing.live_rates_provider', 'metals-api');
        Setting::set('pricing.live_rates_api_key', 'test-key-123');
    }

    /** What the business's own table says, so the test does not pin its figures. */
    private function baseRate(string $metal): float
    {
        return (float) app(SettingsMetalRates::class)->ratePerGram($metal);
    }

    private function rates(): MetalRateProvider
    {
        Cache::forget('pricing.live_rates');

        return app(MetalRateProvider::class);
    }

    /**
     * The documented latest-endpoint reply, with USD as the base.
     *
     * Note that every metal appears twice: XAU is ounces per dollar, USDXAU
     * is dollars per ounce, and the inverted form is listed first — exactly
     * as the provider's own documentation prints it.
     */
    private function documentedReply(): array
    {
        return [
            'success' => true,
            'timestamp' => 1519296206,
            'base' => 'USD',
            'date' => '2026-12-01',
            'rates' => [
                'USD' => 1,
                'XAG' => 0.041405839732253,
                'XAU' => 0.0004831705,
                'XPD' => 0.00084781687155574,
                'USDXAG' => 24.151182694673185,
                'USDXAU' => 2069.6627794950227,
                'USDXPD' => 1179.5000000000057,
            ],
        ];
    }

    public function test_the_key_goes_in_the_query_string_not_a_bearer_header(): void
    {
        Http::fake(['metals-api.com/*' => Http::response($this->documentedReply())]);

        $this->rates()->ratePerGram('18k yellow gold');

        Http::assertSent(function ($request) {
            $this->assertStringContainsString('access_key=test-key-123', $request->url());
            $this->assertEmpty($request->header('Authorization'), 'The key should not also be sent as a bearer token.');

            return true;
        });
    }

    public function test_the_stored_symbols_in_the_endpoint_survive_the_appended_key(): void
    {
        Http::fake(['metals-api.com/*' => Http::response($this->documentedReply())]);

        $this->rates()->ratePerGram('18k yellow gold');

        Http::assertSent(function ($request) {
            $this->assertStringContainsString('symbols=XAU,XAG,XPT,XPD', urldecode($request->url()));
            $this->assertStringContainsString('base=USD', $request->url());

            return true;
        });
    }

    /**
     * The whole point of the alias map: a feed says XAU, an item record says
     * "18k yellow gold", and nothing in between knows they are the same.
     */
    public function test_a_market_code_is_read_as_the_metal_a_jeweller_typed(): void
    {
        Http::fake(['metals-api.com/*' => Http::response($this->documentedReply())]);

        $rate = $this->rates()->ratePerGram('18k yellow gold');

        // 2069.66/oz ÷ 31.1034768 g = 66.54/g fine, × 0.75 for 18k = 49.91.
        $this->assertNotNull($rate, 'The feed quoted gold and it was not recognised.');
        $this->assertEqualsWithDelta(49.91, $rate, 0.05);
    }

    public function test_the_source_line_names_the_feed_and_the_movement(): void
    {
        Http::fake(['metals-api.com/*' => Http::response($this->documentedReply())]);

        $provider = $this->rates();
        $provider->ratePerGram('18k yellow gold');

        $this->assertStringContainsString('live feed', $provider->sourceLabel());
        $this->assertStringContainsString('gold', $provider->sourceLabel());
    }

    /**
     * The failure this whole guard exists for.
     *
     * If the inverted key were read as the price, gold would come out at
     * 0.0004831705/31.1 × 0.75 = about 0.0000117 per gram. A ten gram ring
     * would carry a metal value of roughly one hundredth of a cent, and the
     * only sign of it would be a suspiciously cheap ring.
     */
    public function test_the_inverted_quote_in_the_same_reply_is_never_used_as_a_price(): void
    {
        Http::fake(['metals-api.com/*' => Http::response($this->documentedReply())]);

        $rate = $this->rates()->ratePerGram('18k yellow gold');

        $this->assertGreaterThan(1.0, $rate, 'The inverse was read as the price.');
    }

    /**
     * And if a feed is misconfigured so that only the inverse arrives, the
     * sanity check against the base table has to stop it.
     */
    public function test_a_rate_wildly_off_the_base_table_is_rejected_rather_than_used(): void
    {
        ProviderRow::query()->where('slug', 'metals-api')->update([
            'symbol_aliases' => ['xau' => 'gold'],
        ]);

        Http::fake(['metals-api.com/*' => Http::response($this->documentedReply())]);

        $provider = $this->rates();
        $rate = $provider->ratePerGram('18k yellow gold');

        // Falls back to the business's own table rather than pricing at nil.
        $this->assertEqualsWithDelta($this->baseRate('18k yellow gold'), $rate, 0.01);
        $this->assertStringContainsString('too far from your table', $provider->sourceLabel());
    }

    public function test_the_sanity_check_can_be_turned_off(): void
    {
        Setting::set('pricing.live_rates_sanity_multiple', 0);
        ProviderRow::query()->where('slug', 'metals-api')->update([
            'symbol_aliases' => ['xau' => 'gold'],
        ]);

        Http::fake(['metals-api.com/*' => Http::response($this->documentedReply())]);

        $rate = $this->rates()->ratePerGram('18k yellow gold');

        $this->assertLessThan(0.001, $rate, 'With the check off the raw figure should come through.');
    }

    public function test_an_ordinary_market_movement_is_not_treated_as_a_misconfiguration(): void
    {
        // Gold at roughly double the base table: a large move, not an error.
        $reply = $this->documentedReply();
        $reply['rates']['USDXAU'] = 5100.00;

        Http::fake(['metals-api.com/*' => Http::response($reply)]);

        $provider = $this->rates();
        $rate = $provider->ratePerGram('18k yellow gold');

        $this->assertEqualsWithDelta(122.98, $rate, 0.05);
        $this->assertStringContainsString('live feed', $provider->sourceLabel());
    }

    /**
     * A quota or key problem arrives as HTTP 200 with success:false. Without
     * reading the body, both look identical to "nothing could be read",
     * which tells the shop nothing it can act on.
     */
    public function test_an_error_stated_in_the_body_is_recorded_in_its_own_words(): void
    {
        Http::fake(['metals-api.com/*' => Http::response([
            'success' => false,
            'error' => [
                'code' => 429,
                'info' => 'Your monthly API request volume has been reached. Please upgrade your plan.',
            ],
        ])]);

        $this->rates()->ratePerGram('18k yellow gold');

        $error = MetalRateFetch::query()->latest('id')->value('error');

        $this->assertStringContainsString('monthly API request volume', $error);
        $this->assertStringContainsString('429', $error);
    }

    public function test_a_body_error_still_falls_back_to_the_base_table(): void
    {
        Http::fake(['metals-api.com/*' => Http::response(['success' => false, 'error' => ['code' => 401, 'info' => 'Invalid key.']])]);

        $provider = $this->rates();
        $rate = $provider->ratePerGram('18k yellow gold');

        $this->assertEqualsWithDelta($this->baseRate('18k yellow gold'), $rate, 0.01);
        $this->assertStringContainsString('base rate table', $provider->sourceLabel());
    }

    /**
     * The real refusal, captured from the live service rather than the docs.
     *
     * It arrives as an HTTP 401 carrying the explanation in the body, so the
     * body has to be preferred over the status line — "The feed returned
     * status 401" tells a shop owner nothing about what to do next.
     */
    public function test_the_providers_own_words_beat_the_status_code(): void
    {
        Http::fake(['metals-api.com/*' => Http::response([
            'success' => false,
            'error' => [
                'code' => 401,
                'type' => 'invalid_access_key',
                'info' => 'No API Key was specified or an invalid API Key was specified.',
            ],
        ], 401)]);

        $this->rates()->ratePerGram('18k yellow gold');

        $error = MetalRateFetch::query()->latest('id')->value('error');

        $this->assertStringContainsString('invalid API Key', $error);
        $this->assertStringNotContainsString('returned status', $error);
    }

    /**
     * Bearer is still the default, so every feed configured before these
     * columns existed keeps working exactly as it did.
     */
    public function test_a_provider_without_a_dialect_still_sends_a_bearer_token(): void
    {
        Setting::set('pricing.live_rates_provider', 'custom');
        Setting::set('pricing.live_rates_endpoint', 'https://feed.test/rates');
        ProviderRow::query()->where('slug', 'custom')->update(['endpoint' => 'https://feed.test/rates']);

        Http::fake(['feed.test/*' => Http::response(['rates' => ['gold' => 2069.66]])]);

        $this->rates()->ratePerGram('18k yellow gold');

        Http::assertSent(function ($request) {
            $this->assertSame('Bearer test-key-123', $request->header('Authorization')[0] ?? '');
            $this->assertStringNotContainsString('access_key', $request->url());

            return true;
        });
    }
}
