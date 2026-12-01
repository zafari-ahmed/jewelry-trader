<?php

namespace Database\Seeders;

use App\Models\MetalRateProvider;
use Illuminate\Database\Seeder;

/**
 * The feeds the client listed, seeded as rows.
 *
 * Keys are never seeded: each of these needs an account, and the key belongs
 * in Settings where it is encrypted at rest (rule 3.2).
 *
 * An address and a dialect are seeded only where they have been read from
 * that provider's own documentation. The rest are left blank on purpose — a
 * guessed URL that half-works is worse than an empty field that asks.
 */
class MetalRateProviderSeeder extends Seeder
{
    public function run(): void
    {
        $rows = [
            [
                'slug' => 'metals-api',
                'name' => 'Metals-API',
                // Verified against metals-api.com/documentation. The key is
                // appended from Settings as access_key; this endpoint
                // requires symbols, so they are part of the stored address.
                'endpoint' => 'https://metals-api.com/api/latest?base=USD&symbols=XAU,XAG,XPT,XPD',
                'auth_style' => 'query',
                'auth_parameter' => 'access_key',
                'rates_path' => 'rates',
                // Deliberately the USD-prefixed keys only.
                //
                // With USD as the base this feed answers twice for every
                // metal: XAU is how much gold one dollar buys, and USDXAU is
                // the price of an ounce. Aliasing only the second means the
                // first never reaches the reader at all, so no ordering
                // accident can let the inverse through as a price.
                'symbol_aliases' => [
                    'usdxau' => 'gold',
                    'usdxag' => 'silver',
                    'usdxpt' => 'platinum',
                    'usdxpd' => 'palladium',
                ],
                'quoted_per_ounce' => true,
                'rates_are_inverted' => false,
            ],
            ['slug' => 'goldprice-dev', 'name' => 'goldprice.dev'],
            ['slug' => 'metalflow', 'name' => 'MetalflowAPI'],
            ['slug' => 'twelve-data', 'name' => 'Twelve Data'],
            ['slug' => 'custom', 'name' => 'Custom provider'],
        ];

        foreach ($rows as $row) {
            MetalRateProvider::query()->updateOrCreate(
                ['slug' => $row['slug']],
                array_merge([
                    'is_active' => true,
                    'rates_path' => 'rates',
                    'quoted_per_ounce' => true,
                    'auth_style' => 'bearer',
                ], $row),
            );
        }
    }
}
