<?php

namespace App\Livewire\Settings;

use App\Models\Category;
use App\Models\FieldColorRule;
use App\Services\Inventory\FieldColorResolver;
use Illuminate\Support\Facades\Gate;
use App\Livewire\Concerns\NamesFieldsInMessages;
use Livewire\Component;

/**
 * Settings sub-page for the colour-coded field system. Editing here takes
 * effect on the next render — the rule cache is dropped on write, so no deploy
 * (Module 5 acceptance).
 */
class FieldRules extends Component
{
    use NamesFieldsInMessages;

    public string $category = '';

    public ?int $editingId = null;

    public array $form = [
        'field_name' => '', 'category' => '', 'color' => 'green',
        'is_required' => false, 'section' => 'details', 'label' => '', 'help' => '',
    ];

    public ?string $flash = null;

    /**
     * Categories, managed here rather than seeded and frozen.
     *
     * They were a seeded list with no way to change them, so a dealer who
     * does not sell bracelets but does sell cufflinks had to ask for a
     * deploy. Categories drive the required-field rules below, so they
     * belong on the same page (rule 3.1).
     */
    public array $categoryForm = ['name' => '', 'slug' => ''];

    public ?int $editingCategoryId = null;

    public function editCategory(int $id): void
    {
        $category = Category::findOrFail($id);

        $this->editingCategoryId = $category->id;
        $this->categoryForm = ['name' => $category->name, 'slug' => $category->slug];
    }

    public function cancelCategory(): void
    {
        $this->reset(['editingCategoryId', 'categoryForm']);
    }

    public function saveCategory(): void
    {
        Gate::authorize('manage-field-rules');

        $id = $this->editingCategoryId;

        $data = $this->validate([
            'categoryForm.name' => ['required', 'string', 'max:64'],
            'categoryForm.slug' => [
                'required', 'string', 'max:64', 'regex:/^[a-z][a-z0-9-]*$/',
                'unique:categories,slug'.($id ? ','.$id : ''),
            ],
        ], attributes: [
            'categoryForm.name' => 'category name',
            'categoryForm.slug' => 'category code',
        ])['categoryForm'];

        if ($id) {
            Category::findOrFail($id)->update($data);
        } else {
            Category::create($data + [
                'is_active' => true,
                'sort_order' => (int) Category::max('sort_order') + 1,
            ]);
        }

        $this->cancelCategory();
        $this->flash = 'Categories updated.';
    }

    /**
     * Retire a category rather than delete it.
     *
     * Pieces already catalogued under it keep their record, and its field
     * rules survive in case it comes back. It simply stops being offered.
     */
    public function toggleCategory(int $id): void
    {
        Gate::authorize('manage-field-rules');

        $category = Category::findOrFail($id);
        $category->update(['is_active' => ! $category->is_active]);

        $this->flash = $category->is_active
            ? "{$category->name} is offered again."
            : "{$category->name} is retired — existing pieces keep it, new ones cannot choose it.";
    }

    public function mount(): void
    {
        Gate::authorize('manage-settings');
        Gate::authorize('manage-field-rules');
    }

    public function edit(int $id): void
    {
        $rule = FieldColorRule::findOrFail($id);

        $this->editingId = $rule->id;
        $this->form = [
            'field_name' => $rule->field_name,
            'category' => $rule->category ?? '',
            'color' => $rule->color,
            'is_required' => $rule->is_required,
            'section' => $rule->section,
            'label' => $rule->label ?? '',
            'help' => $rule->help ?? '',
        ];
    }

    public function cancel(): void
    {
        $this->reset(['editingId', 'form']);
    }

    public function save(): void
    {
        Gate::authorize('manage-field-rules');

        $data = $this->validate([
            'form.field_name' => ['required', 'string', 'max:128', 'regex:/^[a-z][a-z0-9_]*$/'],
            'form.category' => ['nullable', 'string', 'exists:categories,slug'],
            'form.color' => ['required', 'in:red,yellow,green,gray,blue'],
            'form.is_required' => ['boolean'],
            'form.section' => ['required', 'string', 'max:64'],
            'form.label' => ['nullable', 'string', 'max:255'],
            'form.help' => ['nullable', 'string', 'max:255'],
        ], messages: ['form.field_name.regex' => 'Use a lowercase snake_case field name.'])['form'];

        $data['category'] = $data['category'] ?: null;
        // A gray field is not applicable, so it cannot also be required.
        $data['is_required'] = $data['color'] === 'gray' ? false : (bool) $data['is_required'];

        FieldColorRule::updateOrCreate(
            $this->editingId
                ? ['id' => $this->editingId]
                : ['model' => FieldColorResolver::MODEL, 'field_name' => $data['field_name'], 'category' => $data['category']],
            $data + ['model' => FieldColorResolver::MODEL],
        );

        $this->cancel();
        $this->flash = 'Field rules updated — the change is live immediately.';
    }

    public function delete(int $id): void
    {
        Gate::authorize('manage-field-rules');

        FieldColorRule::findOrFail($id)->delete();

        $this->flash = 'Rule removed.';
    }

    public function render()
    {
        $resolver = app(FieldColorResolver::class);

        return view('livewire.settings.field-rules', [
            'categories' => Category::query()->active()->orderBy('sort_order')->get(),
            // Retired ones are listed too, so they can be brought back.
            'allCategories' => Category::query()->orderBy('sort_order')->get(),
            // What the intake form will actually show for the chosen category.
            'effective' => $resolver->rulesFor($this->category ?: null),
            'rules' => FieldColorRule::query()->orderBy('sort_order')->get(),
        ])->layout('layouts.admin-livewire', [
            'title' => 'Field Rules',
            'heading' => 'Field Rules',
            'subheading' => 'Which fields are required, suggested or not applicable — per category',
        ]);
    }
}
