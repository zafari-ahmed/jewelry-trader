<?php

namespace App\Livewire\Inventory;

use App\Models\Category;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Setting;
use App\Services\AI\AiCatalogueService;
use App\Services\Inventory\FieldColorResolver;
use App\Services\Inventory\ProductIntakeService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use App\Livewire\Concerns\NamesFieldsInMessages;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * The intake workflow (CLAUDE.md Module 5): photos, then colour-coded field
 * entry, then submit for review.
 *
 * Target is well under five minutes for a representative item, so the happy
 * path is: drop photos, fill the red fields, submit. Everything else is
 * optional and stays out of the way.
 */
class ProductIntake extends Component
{
    use NamesFieldsInMessages;

    use WithFileUploads;

    /** The columns a stone row carries, in the order they are entered. */
    public const STONE_FIELDS = [
        'stone_type', 'origin', 'shape', 'cut', 'estimated_weight_ct',
        'color', 'clarity', 'cut_grade', 'treatment', 'setting_style',
    ];

    public ?Product $product = null;

    public int $step = 1;

    /** @var array<string, mixed> */
    public array $values = [];

    public array $photos = [];

    public array $photoTypes = [];

    /**
     * The stones, as rows on the form.
     *
     * Held here rather than on the product because a stone is only worth
     * saving once the piece it is set in exists, and intake routinely starts
     * before anything has been persisted.
     *
     * @var array<int, array<string, mixed>>
     */
    public array $stones = [];

    public ?string $flash = null;

    public ?string $error = null;

    /** Set while the assistant is working, so the UI can say so. */
    public bool $analysing = false;

    /** The suggested price, with its workings, once one has been produced. */
    public ?array $priceSuggestion = null;

    /** Values as the assistant proposed them, to detect a human's edit. */
    public array $suggestedValues = [];

    public function mount(?Product $product = null): void
    {
        if ($product?->exists) {
            Gate::authorize('view', $product);

            $this->product = $product->load('images', 'currentPricing', 'stock');
            $this->values = app(ProductIntakeService::class)->valuesFor($product);
            $this->stones = $product->gemstones()->get()->map(fn ($stone) => array_map(
                fn ($v) => $v === null ? '' : (string) $v,
                $stone->only(self::STONE_FIELDS),
            ))->all();
            $this->step = 2;

            return;
        }

        Gate::authorize('create', Product::class);

        $this->values = ['sku' => $this->suggestSku()];
    }

    #[Computed]
    public function sections(): Collection
    {
        return app(FieldColorResolver::class)->sectionsFor($this->values['category'] ?? null);
    }

    #[Computed]
    public function missing(): array
    {
        return app(FieldColorResolver::class)->missingRequired($this->values['category'] ?? null, $this->values);
    }

    #[Computed]
    public function completeness(): array
    {
        return app(FieldColorResolver::class)->completeness(
            $this->values['category'] ?? null,
            $this->values,
            $this->product?->manually_overridden_fields ?? [],
            FieldColorResolver::MODEL,
            $this->product?->ai_suggested_fields ?? [],
        );
    }

    /** Colour for one field, given the current value. */
    public function colorFor(array $rule): string
    {
        return app(FieldColorResolver::class)->colorFor(
            $rule,
            $this->values[$rule['field_name']] ?? null,
            $this->product?->manually_overridden_fields ?? [],
            $this->product?->ai_suggested_fields ?? [],
        );
    }

    #[Computed]
    public function aiAvailable(): bool
    {
        return app(AiCatalogueService::class)->isAvailable();
    }

    public function isSuggested(string $field): bool
    {
        return in_array($field, $this->product?->ai_suggested_fields ?? [], true);
    }

    /**
     * Read the photographs and fill the record with suggestions.
     *
     * Nothing is decided here: every value lands yellow for a person to accept
     * or replace, and the price is a band with its workings attached.
     */
    public function analysePhotos(): void
    {
        $this->reset('error', 'flash');

        $product = $this->ensureProduct();

        if ($product->images()->count() === 0) {
            $this->error = 'Take at least one photograph before running the analysis.';

            return;
        }

        $catalogue = app(AiCatalogueService::class);

        try {
            $analysis = $catalogue->analysePhotos($product);
        } catch (\Throwable $e) {
            $this->error = $e->getMessage();

            return;
        }

        if ($analysis['values'] === []) {
            $this->error = 'The photographs were not clear enough for a dependable suggestion. Add more angles, or catalogue by hand.';

            return;
        }

        // Only fill what a person has not already answered themselves.
        $filled = [];

        foreach ($analysis['values'] as $field => $value) {
            if (filled($this->values[$field] ?? null) && ! $this->isSuggested($field)) {
                continue;
            }

            $this->values[$field] = $value;
            $this->suggestedValues[$field] = $value;
            $filled[] = $field;
        }

        $catalogue->markSuggested($product, $filled);

        $this->priceSuggestion = $catalogue
            ->suggestPrice($this->pricingAttributes(), $analysis['gemstones'])
            ->toArray();

        $this->product = $product->fresh(['images', 'currentPricing', 'stock']);
        $this->flash = count($filled).' '.str('field')->plural(count($filled))
            .' suggested from the photographs · '.$analysis['result']->confidenceScore.'% confidence. Check each one.';
    }

    /** Draft the five descriptions from what the record now says. */
    public function generateDescriptions(): void
    {
        $this->reset('error', 'flash');

        $product = $this->ensureProduct();

        try {
            $descriptions = app(AiCatalogueService::class)->describe(array_filter([
                'title' => $this->values['title'] ?? null,
                'category' => $this->values['category'] ?? null,
                'style_period' => $this->values['style_period'] ?? null,
                'metal_type' => $this->values['metal_type'] ?? null,
                'measurements' => $this->values['measurements'] ?? null,
                'brand' => $this->values['brand'] ?? null,
                'condition_notes' => $this->values['condition_notes'] ?? null,
            ]));
        } catch (\Throwable $e) {
            $this->error = $e->getMessage();

            return;
        }

        if ($descriptions === []) {
            $this->error = 'No usable description came back. Try again, or write it by hand.';

            return;
        }

        foreach ($descriptions as $field => $value) {
            $this->values[$field] = $value;
            $this->suggestedValues[$field] = $value;
        }

        app(AiCatalogueService::class)->markSuggested($product, array_keys($descriptions));

        $this->product = $product->fresh();
        $this->flash = count($descriptions).' descriptions drafted. Read them before submitting.';
    }

    /**
     * What the formula needs, in the units it works in.
     *
     * The form holds money in dollars because that is how a person types it;
     * the engine works in cents because that is how money is counted without
     * rounding drift.
     *
     * @return array<string, mixed>
     */
    private function pricingAttributes(): array
    {
        $attributes = $this->values;

        foreach (['labor_cost' => 'labor_cost_cents', 'material_cost' => 'material_cost_cents'] as $field => $key) {
            $entered = $this->values[$field] ?? '';
            $attributes[$key] = $entered === '' ? 0 : (int) round(((float) $entered) * 100);
        }

        // Layer 4 prices a piece that has been sitting differently from one
        // that arrived this morning.
        $attributes['days_in_stock'] = (int) ($this->product?->created_at?->diffInDays(now()) ?? 0);

        return $attributes;
    }

    /** Price the piece by the craftsman's formula, showing every step. */
    public function suggestPrice(): void
    {
        $this->reset('error', 'flash');

        // From the rows on the form, so an unsaved stone still prices.
        $gemstones = array_values(array_filter(
            $this->stones,
            fn (array $stone) => filled($stone['stone_type'] ?? null),
        ));

        $suggestion = app(AiCatalogueService::class)->suggestPrice($this->pricingAttributes(), $gemstones);

        if (! $suggestion->hasValue()) {
            $this->error = 'A price needs at least a metal and a weight: '.implode(', ', $suggestion->missing).'.';

            return;
        }

        $this->priceSuggestion = $suggestion->toArray();
    }

    /** Take the suggested retail price into the record. */
    public function applySuggestedPrice(): void
    {
        if (! $this->priceSuggestion) {
            return;
        }

        $product = $this->ensureProduct();

        foreach ([
            'retail_price' => $this->priceSuggestion['retail_cents'],
            'insurance_value' => $this->priceSuggestion['insurance_cents'],
            'negotiation_min' => $this->priceSuggestion['negotiation_floor_cents'],
        ] as $field => $cents) {
            $this->values[$field] = number_format($cents / 100, 2, '.', '');
            $this->suggestedValues[$field] = $this->values[$field];
        }

        app(AiCatalogueService::class)->markSuggested($product, ['retail_price', 'insurance_value', 'negotiation_min']);

        $this->product = $product->fresh();
        $this->flash = 'Suggested prices applied. They stay marked as suggestions until you accept them.';
    }

    /** A person agreed with the suggestion as it stands. */
    public function acceptSuggestion(string $field): void
    {
        if (! $this->product?->exists) {
            return;
        }

        app(AiCatalogueService::class)->acceptSuggestion($this->product, $field);

        unset($this->suggestedValues[$field]);
        $this->product = $this->product->fresh();
    }

    /** A person rejected the suggestion: the field is cleared for them to fill. */
    public function rejectSuggestion(string $field): void
    {
        if (! $this->product?->exists) {
            return;
        }

        app(AiCatalogueService::class)->recordCorrection(
            $this->product,
            $field,
            $this->suggestedValues[$field] ?? ($this->values[$field] ?? null),
            null,
            auth()->id(),
            'Rejected at intake',
        );

        $this->values[$field] = '';
        unset($this->suggestedValues[$field]);
        $this->product = $this->product->fresh();
    }

    /**
     * The dropdown vocabulary, from settings rather than an enum.
     *
     * @return array<string, array<int, string>>
     */
    #[Computed]
    public function stoneOptions(): array
    {
        return [
            'stone_type' => $this->optionsFor('reference.stone_types'),
            'origin' => $this->optionsFor('reference.stone_origins'),
            'shape' => $this->optionsFor('reference.stone_shapes'),
            'cut' => $this->optionsFor('reference.diamond_cuts'),
            'color' => $this->optionsFor('reference.color_grades'),
            'clarity' => $this->optionsFor('reference.clarity_grades'),
            'cut_grade' => $this->optionsFor('reference.cut_grades'),
            'treatment' => $this->optionsFor('reference.stone_treatments'),
        ];
    }

    /** What still has to be disclosed before this item could be listed. */
    #[Computed]
    public function disclosureBlockers(): array
    {
        $needs = array_map(
            'strtolower',
            (array) Setting::get('reference.treatment_disclosure_required', ['ruby', 'sapphire', 'emerald']),
        );

        $blockers = [];

        foreach ($this->stones as $stone) {
            $type = strtolower(trim((string) ($stone['stone_type'] ?? '')));

            if ($type === '' || trim((string) ($stone['treatment'] ?? '')) !== '') {
                continue;
            }

            foreach ($needs as $needle) {
                if ($needle !== '' && str_contains($type, $needle)) {
                    $blockers[$type] = $stone['stone_type'];

                    break;
                }
            }
        }

        return array_values($blockers);
    }

    public function addStone(): void
    {
        $this->stones[] = array_fill_keys(self::STONE_FIELDS, '');
    }

    public function removeStone(int $index): void
    {
        unset($this->stones[$index]);

        $this->stones = array_values($this->stones);
    }

    private function optionsFor(string $key): array
    {
        $options = Setting::get($key, []);

        return is_array($options) ? array_values(array_filter(array_map('strval', $options))) : [];
    }

    public function goToStep(int $step): void
    {
        $this->step = $step;
    }

    public function updatedPhotos(): void
    {
        $this->validate(['photos.*' => ['image', 'max:12288']]);
    }

    /**
     * 5–15 photos is guidance, not a server-side rule (docs/DECISIONS.md), so
     * the count is shown but never blocks submission.
     */
    public function storePhotos(): void
    {
        if ($this->photos === []) {
            return;
        }

        $this->validate(['photos.*' => ['image', 'max:12288']]);

        $product = $this->ensureProduct();

        foreach ($this->photos as $index => $photo) {
            $path = $photo->store("products/{$product->id}", 'public');

            ProductImage::create([
                'product_id' => $product->id,
                'type' => $this->photoTypes[$index] ?? 'front',
                'file_path' => $path,
                'is_primary' => ! $product->images()->where('is_primary', true)->exists() && $index === 0,
                'sort_order' => $product->images()->count() + $index,
            ]);
        }

        $this->reset('photos', 'photoTypes');
        $this->product = $product->fresh('images');
        $this->flash = 'Photos added.';
    }

    public function setPrimary(int $imageId): void
    {
        $this->product->images()->update(['is_primary' => false]);
        ProductImage::whereKey($imageId)->update(['is_primary' => true]);

        $this->product = $this->product->fresh('images');
    }

    public function removePhoto(int $imageId): void
    {
        ProductImage::whereKey($imageId)->delete();

        $this->product = $this->product->fresh('images');
    }

    public function saveDraft(): void
    {
        $this->persist();

        $this->flash = 'Draft saved.';
    }

    public function submitForReview(): void
    {
        $this->reset('error', 'flash');

        $product = $this->persist();

        try {
            // Server-side gate: the browser's view of the rules is a convenience.
            app(ProductIntakeService::class)->submitForReview($product, $this->values);
        } catch (\RuntimeException $e) {
            $this->error = $e->getMessage();

            return;
        }

        $this->product = $product->fresh();
        $this->flash = 'Submitted for review.';
        $this->step = 3;
    }

    /**
     * Log any suggestion a person changed rather than accepted. This is what
     * turns day-to-day corrections into a record of where the assistant is
     * weak.
     */
    private function captureCorrections(Product $product): void
    {
        $catalogue = app(AiCatalogueService::class);

        foreach ($this->suggestedValues as $field => $suggested) {
            $current = $this->values[$field] ?? null;

            if ((string) $current === (string) $suggested) {
                continue;
            }

            $catalogue->recordCorrection($product, $field, $suggested, $current, auth()->id());

            unset($this->suggestedValues[$field]);
        }
    }

    private function persist(): Product
    {
        $this->product?->exists
            ? Gate::authorize('update', $this->product)
            : Gate::authorize('create', Product::class);

        // A draft is allowed to be incomplete — that is what a draft is, and
        // Module 5 has staff photograph a piece before they type anything
        // about it. Requiring a title here made the first step of the
        // documented workflow impossible: "Add photos" calls through to this
        // method, the title rule failed, and the message rendered on a step
        // of the wizard the person could not see. The button did nothing at
        // all, with no explanation.
        //
        // The red fields, title among them, are enforced server-side where
        // they belong: submitForReview() refuses an incomplete record.
        $this->validate([
            'values.sku' => ['required', 'string', 'max:64', 'unique:products,sku'.($this->product?->id ? ','.$this->product->id : '')],
            'values.title' => ['nullable', 'string', 'max:255'],
            'values.weight_grams' => ['nullable', 'numeric', 'min:0'],
            'values.labor_cost' => ['nullable', 'numeric', 'min:0'],
            'values.material_cost' => ['nullable', 'numeric', 'min:0'],
            'values.retail_price' => ['nullable', 'numeric', 'min:0'],
            'values.acquisition_value' => ['nullable', 'numeric', 'min:0'],
            'stones.*.estimated_weight_ct' => ['nullable', 'numeric', 'min:0'],
        ], attributes: ['values.sku' => 'SKU', 'values.title' => 'item title']);

        // The working travels with the price it produced, so the figure can
        // still be explained after the rates behind it have moved.
        $this->product = app(ProductIntakeService::class)->save(
            $this->product,
            $this->values,
            auth()->id(),
            $this->priceSuggestion,
        );

        app(ProductIntakeService::class)->saveStones($this->product, $this->stones);

        if ($this->suggestedValues !== []) {
            $this->captureCorrections($this->product);
        }

        $this->product = $this->product->fresh(['currentPricing', 'stock', 'images', 'gemstones']);

        return $this->product;
    }

    private function ensureProduct(): Product
    {
        return $this->product?->exists ? $this->product : $this->persist();
    }

    private function suggestSku(): string
    {
        $last = Product::query()->where('sku', 'like', 'EST-%')->orderByDesc('id')->value('sku');
        // Digits only: FILTER_SANITIZE_NUMBER_INT keeps the hyphen and turns
        // EST-4363 into -4363, which produced SKUs like EST--4362.
        $next = $last ? ((int) preg_replace('/\D/', '', $last)) + 1 : 4001;

        return 'EST-'.$next;
    }

    public function render()
    {
        return view('livewire.inventory.product-intake', [
            'locations' => Location::query()->active()->orderBy('name')->get(),
            'categories' => Category::query()->active()->orderBy('sort_order')->get(),
            'imageTypes' => ['front', 'back', 'side', 'hallmark', 'gemstone', 'clasp', 'movement', 'signature', 'packaging', 'certificate'],
        ])->layout('layouts.admin-livewire', [
            'title' => 'Add / Edit Item',
            'heading' => 'Add / Edit Item',
            'subheading' => $this->product?->exists
                ? "{$this->product->sku} · ".str($this->product->status)->headline().($this->product->intakeMinutes() ? " · intake {$this->product->intakeMinutes()} min" : '')
                : 'New record',
        ]);
    }
}
