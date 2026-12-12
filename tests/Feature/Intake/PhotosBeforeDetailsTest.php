<?php

namespace Tests\Feature\Intake;

use App\Livewire\Inventory\ProductIntake;
use App\Models\Location;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\FieldColorRuleSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Photographs come first, which is the whole shape of Module 5's workflow:
 * "Upload 5–15 photos", then "Field entry". Staff photograph a piece while
 * it is in front of them and type about it afterwards.
 *
 * It did not work. Adding a photograph saved the record, saving the record
 * demanded a title, and the resulting message rendered on a step of the
 * wizard that was not on screen — so the button did nothing whatsoever and
 * said nothing about why. Reported from the shop as "Add Photo doesn't
 * respond", and it had been that way since the workflow was built.
 */
class PhotosBeforeDetailsTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(FieldColorRuleSeeder::class);

        Storage::fake('public');

        $location = Location::factory()->create();
        $this->staff = User::factory()->create(['location_id' => $location->id]);
        $this->staff->assignRole('sales-staff');
    }

    public function test_a_photograph_can_be_added_before_anything_is_typed(): void
    {
        Livewire::actingAs($this->staff)->test(ProductIntake::class)
            ->set('photos', [UploadedFile::fake()->image('front.jpg')])
            ->set('photoTypes', ['front'])
            ->call('storePhotos')
            ->assertHasNoErrors();

        $product = Product::query()->latest('id')->first();

        $this->assertNotNull($product, 'No draft was created to hang the photograph on.');
        $this->assertSame(1, $product->images()->count());
        $this->assertSame('draft', $product->status);
    }

    public function test_the_untitled_draft_is_stored_with_an_empty_title_not_refused(): void
    {
        Livewire::actingAs($this->staff)->test(ProductIntake::class)
            ->set('photos', [UploadedFile::fake()->image('front.jpg')])
            ->call('storePhotos')
            ->assertHasNoErrors();

        $this->assertSame('', Product::query()->latest('id')->first()->title);
    }

    /**
     * The safety property behind the fix: relaxing the draft rule must not
     * relax the gate that matters. Red fields are still enforced on the
     * server at submission, which is where Module 5 puts them.
     */
    public function test_an_untitled_draft_still_cannot_be_submitted_for_review(): void
    {
        $component = Livewire::actingAs($this->staff)->test(ProductIntake::class)
            ->set('photos', [UploadedFile::fake()->image('front.jpg')])
            ->call('storePhotos')
            ->call('submitForReview');

        $product = Product::query()->latest('id')->first();

        $this->assertSame('draft', $product->status, 'An untitled piece reached review.');
        $this->assertNull($product->submitted_for_review_at);
        $component->assertSet('error', fn ($error) => $error !== null && str_contains($error, 'required'));
    }

    public function test_a_second_photograph_attaches_to_the_same_draft(): void
    {
        $component = Livewire::actingAs($this->staff)->test(ProductIntake::class)
            ->set('photos', [UploadedFile::fake()->image('front.jpg')])
            ->call('storePhotos');

        $component
            ->set('photos', [UploadedFile::fake()->image('back.jpg')])
            ->call('storePhotos');

        $this->assertSame(1, Product::query()->count(), 'A second photograph started a second record.');
        $this->assertSame(2, Product::query()->first()->images()->count());
    }

    /**
     * A rule broken on any step has to be visible from the step you are on.
     * The duplicate-SKU case is the one a person can actually hit.
     */
    public function test_a_failure_on_another_step_is_reported_rather_than_silent(): void
    {
        Product::factory()->create(['sku' => 'EST-9001']);

        Livewire::actingAs($this->staff)->test(ProductIntake::class)
            ->set('values.sku', 'EST-9001')
            ->set('photos', [UploadedFile::fake()->image('front.jpg')])
            ->call('storePhotos')
            ->assertHasErrors('values.sku')
            ->assertSee('This could not be saved yet.');
    }
}
