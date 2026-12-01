<div>
    @include('livewire.settings.partials-saved')

    <form wire:submit="save" class="grid gap-16 xl:grid-split">
        <div class="flex flex-col gap-16">

            {{-- ---- The foundation ------------------------------------------
                 The four steps always run. Only the percentages change. --}}
            <x-ui.card title="The craftsman's formula" meta="The floor under every price. Four steps, always in this order.">
                <p class="text-caption text-muted">
                    A markup is never added. It is subtracted from 100% and the running price divided by
                    what remains, so the markup lands on the final price rather than on the starting one.
                </p>

                <div class="mt-15 grid gap-15 md:grid-cols-2">
                    @foreach ([
                        ['formula_overhead_percent', 'Overhead cost (%)', 'Step 2 · 0–50'],
                        ['formula_design_percent', 'Design cost (%)', 'Step 2 · 0–50'],
                        ['formula_wholesale_commission_percent', 'Wholesale agent commission (%)', 'Step 3 · 0–30'],
                        ['formula_retail_commission_percent', 'Retail agent commission (%)', 'Step 4 · 0–80'],
                    ] as [$key, $label, $help])
                        <div>
                            <label class="mb-5 block text-label font-semibold">{{ $label }}</label>
                            <x-ui.input wire:model.live.debounce.400ms="state.{{ $key }}" :status="$errors->has('state.'.$key) ? 'red' : null" />
                            <div class="mt-4 text-caption text-muted">{{ $help }}</div>
                            @error('state.'.$key)<div class="mt-4 text-caption text-status-required">{{ $message }}</div>@enderror
                        </div>
                    @endforeach
                </div>

                <div class="mt-15 border-t border-rule pt-12">
                    <x-ui.eyebrow class="mb-8">Switch a step off to test a strategy</x-ui.eyebrow>
                    <div class="flex flex-col gap-8">
                        @foreach ([
                            ['formula_step2_enabled', 'Step 2 · Basic price'],
                            ['formula_step3_enabled', 'Step 3 · Wholesale price'],
                            ['formula_step4_enabled', 'Step 4 · Retail price'],
                        ] as [$key, $label])
                            <label class="flex items-center gap-10 text-body-sm">
                                <input type="checkbox" wire:model.live="state.{{ $key }}" class="size-16 accent-navy">
                                {{ $label }}
                            </label>
                        @endforeach
                    </div>
                    <p class="mt-8 text-caption text-muted">
                        A step that is off passes the price straight through, and the working says so rather
                        than quietly showing a figure that skipped a stage.
                    </p>
                </div>

                <div class="mt-15 border-t border-rule pt-12">
                    <x-ui.eyebrow class="mb-8">Retail rounding</x-ui.eyebrow>
                    <label class="flex items-center gap-10 text-body-sm">
                        <input type="checkbox" wire:model.live="state.formula_rounding_enabled" class="size-16 accent-navy">
                        Round the retail price up for presentation
                    </label>
                    <div class="mt-10 max-w-200">
                        <label class="mb-5 block text-label font-semibold">To the nearest ($)</label>
                        <x-ui.input wire:model.live.debounce.400ms="state.formula_rounding_increment" :status="$errors->has('state.formula_rounding_increment') ? 'red' : null" />
                        @error('state.formula_rounding_increment')<div class="mt-4 text-caption text-status-required">{{ $message }}</div>@enderror
                    </div>
                    <p class="mt-8 text-caption text-muted">$10.46 is not a price anybody writes on a ticket. $10.50 is.</p>
                </div>
            </x-ui.card>

            {{-- Percentages are abstract; what they do to a real piece is not. --}}
            <x-ui.card title="What those percentages do" meta="An Art Deco platinum ring: $180 bench work on $1,200 of metal and stones">
                @foreach ($this->preview['steps'] as [$label, $detail, $value])
                    <div class="flex flex-wrap items-baseline justify-between gap-10 border-b border-rule py-7 last:border-0">
                        <div>
                            <div class="text-caption-lg font-semibold">{{ $label }}</div>
                            <div class="text-caption text-muted">{{ $detail }}</div>
                        </div>
                        <span class="font-serif text-card-title font-semibold">
                            {{ $value === null ? '—' : '$'.number_format($value / 100, 2) }}
                        </span>
                    </div>
                @endforeach
                <div class="mt-12 flex items-baseline justify-between gap-10 border-t border-hairline pt-10">
                    <span class="text-label font-semibold uppercase tracking-brand text-muted">Retail</span>
                    <span class="font-serif text-display-xs font-semibold text-gold-ink">${{ number_format($this->preview['final'] / 100, 2) }}</span>
                </div>
            </x-ui.card>

            <x-ui.card title="Percentages per category" meta="A watch does not carry a ring's economics">
                <div class="overflow-x-auto">
                    <table class="w-full text-body-sm">
                        <thead>
                            <tr class="text-label uppercase tracking-brand text-muted">
                                <th class="py-6 text-left font-semibold">Category</th>
                                <th class="py-6 text-right font-semibold">Overhead</th>
                                <th class="py-6 text-right font-semibold">Design</th>
                                <th class="py-6 text-right font-semibold">Wholesale</th>
                                <th class="py-6 text-right font-semibold">Retail</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach (($state['formula_category_overrides'] ?? []) as $category => $values)
                                <tr class="border-t border-rule" wire:key="cat-{{ $loop->index }}">
                                    <td class="py-7 pr-10">{{ str($category)->headline() }}</td>
                                    @foreach (['overhead', 'design', 'wholesale', 'retail'] as $part)
                                        <td class="py-5 pl-6">
                                            <x-ui.input wire:model="state.formula_category_overrides.{{ $category }}.{{ $part }}" class="w-80 text-right" />
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="mt-10 text-caption text-muted">
                    Anything not listed uses the house percentages above
                    ({{ collect($houseRates)->map(fn ($v, $k) => $k.' '.rtrim(rtrim(number_format($v, 2), '0'), '.').'%')->implode(' · ') }}).
                </p>
            </x-ui.card>

            <x-ui.card title="Standard labour per category" meta="Used when the item record carries no labour cost of its own">
                <div class="grid gap-10 md:grid-cols-2">
                    @foreach (($state['formula_default_labour_by_category'] ?? []) as $name => $value)
                        <div class="flex items-center gap-10" wire:key="labour-{{ $loop->index }}">
                            <span class="min-w-0 flex-1 truncate text-body-sm">{{ str($name)->headline() }}</span>
                            <x-ui.input wire:model="state.formula_default_labour_by_category.{{ $name }}" class="w-200" />
                        </div>
                    @endforeach
                </div>
            </x-ui.card>
        </div>

        <div class="flex flex-col gap-16">

            {{-- ---- Layer 1 -------------------------------------------------- --}}
            <x-ui.card title="Layer 1 · Base rates" meta="Always available. What every other layer falls back to.">
                @foreach ([
                    ['metal_rates_per_gram', 'Metal value per gram'],
                    ['gemstone_rates_per_carat', 'Gemstone value per carat'],
                ] as [$key, $label])
                    <x-ui.eyebrow class="{{ $loop->first ? 'mb-8' : 'mb-8 mt-15' }}">{{ $label }}</x-ui.eyebrow>
                    <div class="grid gap-10 md:grid-cols-2">
                        @foreach (($state[$key] ?? []) as $name => $rate)
                            <div class="flex items-center gap-10" wire:key="{{ $key }}-{{ $loop->index }}">
                                <span class="min-w-0 flex-1 truncate text-body-sm">{{ str($name)->headline() }}</span>
                                <x-ui.input wire:model="state.{{ $key }}.{{ $name }}" class="w-150" />
                            </div>
                        @endforeach
                    </div>
                @endforeach
            </x-ui.card>

            {{-- ---- Layer 2 -------------------------------------------------- --}}
            <x-ui.card title="Layer 2 · Live metal rates" meta="Off prices metal from the table above. On prices it at the market.">
                <label class="flex items-center gap-10 text-body-sm">
                    <input type="checkbox" wire:model.live="state.layer_live_rates_enabled" class="size-16 accent-navy">
                    Use a live market feed for metal
                </label>

                <div class="mt-12 flex flex-col gap-12" @if (! ($state['layer_live_rates_enabled'] ?? false)) hidden @endif>
                    <div>
                        <label class="mb-5 block text-label font-semibold">Provider</label>
                        <x-ui.select wire:model.live="state.live_rates_provider">
                            <option value="">Configured by hand below</option>
                            @foreach ($providers as $provider)
                                <option value="{{ $provider->slug }}">{{ $provider->name }}</option>
                            @endforeach
                        </x-ui.select>
                        <div class="mt-4 text-caption text-muted">Providers are records, so adding one needs no deploy.</div>
                    </div>

                    <div>
                        <label class="mb-5 block text-label font-semibold">Feed URL</label>
                        <x-ui.input wire:model="state.live_rates_endpoint" placeholder="https://…" :status="$errors->has('state.live_rates_endpoint') ? 'red' : null" />
                        @error('state.live_rates_endpoint')<div class="mt-4 text-caption text-status-required">{{ $message }}</div>@enderror
                    </div>
                    <div>
                        <label class="mb-5 block text-label font-semibold">Feed key</label>
                        <x-ui.input wire:model="state.live_rates_api_key" type="password"
                            :placeholder="$this->masked('live_rates_api_key') ?? 'Not set'" />
                        <div class="mt-4 text-caption text-muted">Stored encrypted. Leave blank to keep the key already saved.</div>
                    </div>
                    <div>
                        <label class="mb-5 block text-label font-semibold">Where the rates sit in the response</label>
                        <x-ui.input wire:model="state.live_rates_path" placeholder="rates" />
                    </div>

                    {{--
                        How the key is presented, and which way round the
                        numbers are. A provider chosen above carries its own
                        answers to these; they are here for a feed configured
                        by hand, so a new one never needs a deploy.
                    --}}
                    <div class="grid gap-12 sm:grid-cols-2">
                        <div>
                            <label class="mb-5 block text-label font-semibold">How the feed wants its key</label>
                            <x-ui.select wire:model.live="state.live_rates_auth_style">
                                @foreach ([
                                    'bearer' => 'Authorization header (bearer token)',
                                    'query' => 'Part of the address',
                                    'header' => 'A named header',
                                    'none' => 'No key needed',
                                ] as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </x-ui.select>
                        </div>
                        <div @if (in_array($state['live_rates_auth_style'] ?? 'bearer', ['bearer', 'none'], true)) hidden @endif>
                            <label class="mb-5 block text-label font-semibold">Parameter or header name</label>
                            <x-ui.input wire:model="state.live_rates_auth_parameter" placeholder="access_key" />
                        </div>
                    </div>

                    <label class="flex items-center gap-10 text-body-sm">
                        <input type="checkbox" wire:model="state.live_rates_quoted_per_ounce" class="size-16 accent-navy">
                        The feed quotes per troy ounce
                    </label>
                    <label class="flex items-start gap-10 text-body-sm">
                        <input type="checkbox" wire:model="state.live_rates_inverted" class="mt-3 size-16 accent-navy">
                        <span>
                            The feed quotes metal per dollar, not the price
                            <span class="mt-3 block text-caption text-muted">
                                Some feeds answer how much metal a dollar buys. Read the wrong way round that is
                                silently wrong rather than broken, which is what the check below is for.
                            </span>
                        </span>
                    </label>

                    <div>
                        <label class="mb-5 block text-label font-semibold">Refuse a live rate this far from your table</label>
                        <div class="flex items-center gap-10">
                            <x-ui.input wire:model="state.live_rates_sanity_multiple" class="w-80" />
                            <span class="text-body-sm text-muted">× above or below</span>
                        </div>
                        <div class="mt-4 text-caption text-muted">
                            A rate further out than this is treated as a misconfiguration rather than a market move:
                            your own table is used instead and the price working says so. Set 0 to stop checking.
                        </div>
                    </div>

                    <div>
                        <x-ui.eyebrow class="mb-8">Metals to take from the feed</x-ui.eyebrow>
                        <div class="flex flex-wrap gap-14">
                            @foreach (['gold', 'silver', 'platinum', 'palladium'] as $metal)
                                <label class="flex items-center gap-8 text-body-sm">
                                    <input type="checkbox" wire:model="state.live_rates_metals" value="{{ $metal }}" class="size-16 accent-navy">
                                    {{ ucfirst($metal) }}
                                </label>
                            @endforeach
                        </div>
                    </div>

                    {{-- What happens when it goes wrong is the part that
                         actually decides whether the shop keeps working. --}}
                    <div class="border-t border-rule pt-12">
                        <x-ui.eyebrow class="mb-8">If the feed is unavailable</x-ui.eyebrow>
                        <div class="flex flex-col gap-8">
                            @foreach ([
                                ['base', 'Use your own base rate table', 'The shop is unaffected. Recommended.'],
                                ['last_known', 'Use the last rate the feed returned', 'Closer to the market, but the working says how old it is.'],
                                ['hold', 'Refuse to price the metal', 'Nothing is quoted from a stale rate — and nothing is quoted at all.'],
                            ] as [$value, $label, $help])
                                <label class="flex items-start gap-10 text-body-sm">
                                    <input type="radio" wire:model.live="state.live_rates_failure_behaviour" value="{{ $value }}" class="mt-3 size-15 accent-navy">
                                    <span>
                                        {{ $label }}
                                        <span class="block text-caption text-muted">{{ $help }}</span>
                                    </span>
                                </label>
                            @endforeach
                        </div>
                    </div>

                    <div class="grid gap-10 md:grid-cols-2">
                        <div>
                            <label class="mb-5 block text-label font-semibold">Alert after this many failures</label>
                            <x-ui.input wire:model="state.live_rates_alert_after_failures" />
                        </div>
                        <div>
                            <label class="mb-5 block text-label font-semibold">Re-check every (seconds)</label>
                            <x-ui.input wire:model="state.live_rates_cache_seconds" :status="$errors->has('state.live_rates_cache_seconds') ? 'red' : null" />
                        </div>
                    </div>
                    <div>
                        <label class="mb-5 block text-label font-semibold">Alert recipients</label>
                        <x-ui.input wire:model="state.live_rates_alert_recipients" placeholder="manager@example.com, owner@example.com" />
                        <div class="mt-4 text-caption text-muted">One message per run of failures, not one per failure.</div>
                    </div>
                    <div class="max-w-200">
                        <label class="mb-5 block text-label font-semibold">Timeout (seconds)</label>
                        <x-ui.input wire:model="state.live_rates_timeout_seconds" :status="$errors->has('state.live_rates_timeout_seconds') ? 'red' : null" />
                    </div>

                    {{-- Proof it works, rather than a promise that it should. --}}
                    <div class="border-t border-rule pt-12">
                        <div class="flex flex-wrap items-center gap-9">
                            <x-ui.button wire:click="testConnection" type="button">Test connection</x-ui.button>
                            @if ($consecutiveFailures > 0)
                                <span class="text-caption text-status-required">{{ $consecutiveFailures }} consecutive {{ str('failure')->plural($consecutiveFailures) }}</span>
                            @endif
                        </div>

                        @if ($feedResult)
                            <div class="mt-10 rounded-surface border border-status-valid bg-status-valid-ground px-14 py-10 text-caption text-status-valid">{{ $feedResult }}</div>
                        @endif
                        @if ($feedError)
                            <div class="mt-10 rounded-surface border border-status-required bg-status-required-ground px-14 py-10 text-caption text-status-required">{{ $feedError }}</div>
                        @endif

                        @if ($lastFetch)
                            <div class="mt-12">
                                <x-ui.eyebrow class="mb-6">Last successful fetch</x-ui.eyebrow>
                                <div class="text-caption text-muted">{{ $lastFetch->created_at->diffForHumans() }} · {{ $lastFetch->created_at->format('j M Y, H:i') }}</div>
                                <div class="mt-6 flex flex-wrap gap-12 text-caption">
                                    @foreach (($lastFetch->rates ?? []) as $metal => $perGram)
                                        <span><strong>{{ str($metal)->headline() }}</strong> ${{ number_format($perGram, 2) }}/g</span>
                                    @endforeach
                                </div>
                            </div>
                        @else
                            <div class="mt-12 text-caption text-muted">The feed has not yet returned anything.</div>
                        @endif

                        @if ($recentFetches->isNotEmpty())
                            <div class="mt-12">
                                <x-ui.eyebrow class="mb-6">Recent calls</x-ui.eyebrow>
                                @foreach ($recentFetches as $fetch)
                                    <div class="flex flex-wrap items-baseline justify-between gap-10 border-b border-rule py-5 last:border-0 text-caption">
                                        <span class="{{ $fetch->succeeded ? 'text-status-valid' : 'text-status-required' }}">
                                            {{ $fetch->succeeded ? 'OK' : 'Failed' }}{{ $fetch->was_test ? ' (test)' : '' }}
                                            @if ($fetch->error) — {{ $fetch->error }} @endif
                                        </span>
                                        <span class="text-muted">{{ $fetch->created_at->diffForHumans() }}@if ($fetch->duration_ms) · {{ $fetch->duration_ms }}ms @endif</span>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>

                    <p class="text-caption text-muted">
                        A feed that is unreachable or slow never stops a piece being catalogued: the working
                        always says which source answered.
                    </p>
                </div>
            </x-ui.card>

            {{-- ---- Layer 3 -------------------------------------------------- --}}
            <x-ui.card title="Layer 3 · Maker, period and condition" meta="Applied to the formula's retail price, not to the metal value">
                <label class="flex items-center gap-10 text-body-sm">
                    <input type="checkbox" wire:model.live="state.layer_multipliers_enabled" class="size-16 accent-navy">
                    Apply these multipliers
                </label>

                <div class="mt-12 flex flex-col gap-15" @if (! ($state['layer_multipliers_enabled'] ?? false)) hidden @endif>
                    @foreach ([
                        ['brand_premiums', 'Maker'],
                        ['period_premiums', 'Period'],
                        ['condition_adjustments', 'Condition'],
                    ] as [$key, $label])
                        <x-pricing.rate-rows :table="$key" :label="$label" :rows="$state[$key] ?? []" />
                    @endforeach
                </div>
            </x-ui.card>

            {{-- ---- Layer 4 -------------------------------------------------- --}}
            <x-ui.card title="Layer 4 · Market adjustments" meta="Category demand, the season, and how long the piece has sat">
                <label class="flex items-center gap-10 text-body-sm">
                    <input type="checkbox" wire:model.live="state.layer_market_enabled" class="size-16 accent-navy">
                    Apply market adjustments
                </label>

                <div class="mt-12 flex flex-col gap-15" @if (! ($state['layer_market_enabled'] ?? false)) hidden @endif>
                    @foreach ([
                        ['category_demand', 'Category demand'],
                        ['seasonal_demand', 'By month'],
                        ['regional_demand', 'By region'],
                        ['inventory_age_adjustments', 'Days in stock'],
                    ] as [$key, $label])
                        <x-pricing.rate-rows :table="$key" :label="$label" :rows="$state[$key] ?? []" />
                    @endforeach
                </div>
            </x-ui.card>

            <x-ui.card title="Around the suggested price">
                <div class="flex flex-col gap-15">
                    @foreach ([
                        ['insurance_multiplier', 'Insurance multiplier'],
                        ['suggestion_band_percent', 'Suggestion band (±%)'],
                        ['negotiation_floor_percent', 'Negotiation floor (% of retail)'],
                    ] as [$key, $label])
                        <div>
                            <label class="mb-5 block text-label font-semibold">{{ $label }}</label>
                            <x-ui.input wire:model="state.{{ $key }}" :status="$errors->has('state.'.$key) ? 'red' : null" />
                            @error('state.'.$key)<div class="mt-4 text-caption text-status-required">{{ $message }}</div>@enderror
                        </div>
                    @endforeach
                </div>
            </x-ui.card>

            <x-ui.button type="submit" variant="primary">Save pricing settings</x-ui.button>
        </div>
    </form>
</div>
