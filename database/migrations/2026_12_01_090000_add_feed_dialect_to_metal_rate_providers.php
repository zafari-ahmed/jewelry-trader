<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The four things that actually differ between metals feeds.
 *
 * The original table carried the endpoint, the path to the rates and the
 * weight unit, on the assumption that those were the whole of it. Reading a
 * real provider's documentation turned up three more, and every one of them
 * is a dialect choice rather than a vendor name — so they belong here as
 * columns, not in a class per supplier (rule 3.3).
 *
 *   auth_style / auth_parameter  how the key is presented: a bearer token,
 *                                a query parameter such as access_key, or a
 *                                named header.
 *   symbol_aliases               feeds quote metals as market codes (XAU),
 *                                not as the words a jeweller types into an
 *                                item record (gold).
 *   rates_are_inverted           some feeds answer "how much metal per unit
 *                                of currency" rather than the price. See the
 *                                note in LiveMetalRates: this one is
 *                                dangerous because it fails quietly.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('metal_rate_providers', function (Blueprint $table) {
            // Bearer stays the default so existing rows behave as before.
            $table->string('auth_style')->default('bearer')->after('endpoint');
            $table->string('auth_parameter')->nullable()->after('auth_style');
            $table->json('symbol_aliases')->nullable()->after('rates_path');
            $table->boolean('rates_are_inverted')->default(false)->after('quoted_per_ounce');
        });
    }

    public function down(): void
    {
        Schema::table('metal_rate_providers', function (Blueprint $table) {
            $table->dropColumn(['auth_style', 'auth_parameter', 'symbol_aliases', 'rates_are_inverted']);
        });
    }
};
