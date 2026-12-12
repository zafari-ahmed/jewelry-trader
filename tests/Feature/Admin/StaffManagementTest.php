<?php

namespace Tests\Feature\Admin;

use App\Livewire\Admin\StaffList;
use App\Livewire\Settings\FieldRules;
use App\Models\Category;
use App\Models\Location;
use App\Models\User;
use Database\Seeders\FieldColorRuleSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Putting a person in a role.
 *
 * Six roles were seeded in Module 8 and there was no screen anywhere that
 * could assign one, so the only account that could exist was the Super Admin
 * made from the command line. The role model was real and entirely
 * unreachable.
 */
class StaffManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(SettingsSeeder::class);
    }

    private function withRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user->fresh();
    }

    private function superAdmin(): User
    {
        return $this->withRole(RolesAndPermissionsSeeder::SUPER_ADMIN);
    }

    public function test_a_super_admin_can_create_a_salesperson(): void
    {
        $location = Location::factory()->create();

        Livewire::actingAs($this->superAdmin())->test(StaffList::class)
            ->set('form.name', 'Kayla Norris')
            ->set('form.email', 'kayla@example.com')
            ->set('form.job_title', 'Sales associate')
            ->set('form.role', 'sales-staff')
            ->set('form.location_id', $location->id)
            ->set('password', 'a-long-enough-passphrase')
            ->call('save')
            ->assertHasNoErrors();

        $created = User::where('email', 'kayla@example.com')->first();

        $this->assertNotNull($created);
        $this->assertTrue($created->hasRole('sales-staff'));
        $this->assertSame($location->id, $created->location_id);
        $this->assertTrue($created->is_active);
    }

    /**
     * The password is cast `hashed` on the model, so hashing it again in the
     * component would store a hash of a hash and the account could never be
     * signed into with the password its owner was handed.
     */
    public function test_the_new_account_can_actually_sign_in_with_its_password(): void
    {
        Livewire::actingAs($this->superAdmin())->test(StaffList::class)
            ->set('form.name', 'Kayla Norris')
            ->set('form.email', 'kayla@example.com')
            ->set('form.role', 'sales-staff')
            ->set('password', 'a-long-enough-passphrase')
            ->call('save');

        $this->assertTrue(Hash::check('a-long-enough-passphrase', User::where('email', 'kayla@example.com')->first()->password));
    }

    public function test_a_salesperson_gets_the_register_and_nothing_administrative(): void
    {
        Livewire::actingAs($this->superAdmin())->test(StaffList::class)
            ->set('form.name', 'Kayla Norris')
            ->set('form.email', 'kayla@example.com')
            ->set('form.role', 'sales-staff')
            ->set('password', 'a-long-enough-passphrase')
            ->call('save');

        $created = User::where('email', 'kayla@example.com')->first();

        $this->assertTrue($created->can('use-pos'));
        $this->assertFalse($created->can('manage-settings'));
        $this->assertFalse($created->can('manage-users'));
        $this->assertFalse($created->can('view-all-commissions'));
    }

    public function test_an_empty_password_on_an_edit_leaves_the_existing_one_alone(): void
    {
        $person = $this->withRole('sales-staff');
        $before = $person->password;

        Livewire::actingAs($this->superAdmin())->test(StaffList::class)
            ->call('edit', $person->id)
            ->set('form.job_title', 'Senior associate')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame($before, $person->fresh()->password);
        $this->assertSame('Senior associate', $person->fresh()->job_title);
    }

    // ---- The two safeguards -------------------------------------------

    public function test_nobody_can_retire_their_own_account(): void
    {
        $admin = $this->superAdmin();

        Livewire::actingAs($admin)->test(StaffList::class)
            ->call('toggleActive', $admin->id)
            ->assertHasErrors();

        $this->assertTrue($admin->fresh()->is_active);
    }

    public function test_nobody_can_demote_themselves_out_of_managing_people(): void
    {
        $admin = $this->superAdmin();

        Livewire::actingAs($admin)->test(StaffList::class)
            ->call('edit', $admin->id)
            ->set('form.role', 'sales-staff')
            ->call('save')
            ->assertHasErrors('form.role');

        $this->assertTrue($admin->fresh()->hasRole(RolesAndPermissionsSeeder::SUPER_ADMIN));
    }

    /** manage-users staffs a shop; it is not a route to promoting yourself. */
    public function test_someone_without_super_admin_cannot_create_one(): void
    {
        $manager = $this->withRole('store-manager');
        $manager->givePermissionTo('manage-users');

        Livewire::actingAs($manager->fresh())->test(StaffList::class)
            ->set('form.name', 'A New Admin')
            ->set('form.email', 'new-admin@example.com')
            ->set('form.role', RolesAndPermissionsSeeder::SUPER_ADMIN)
            ->set('password', 'a-long-enough-passphrase')
            ->call('save')
            ->assertHasErrors('form.role');

        $this->assertNull(User::where('email', 'new-admin@example.com')->first());
    }

    public function test_someone_without_the_permission_cannot_reach_the_screen_at_all(): void
    {
        Livewire::actingAs($this->withRole('sales-staff'))
            ->test(StaffList::class)
            ->assertForbidden();
    }

    /** Their name is on orders and approvals, so retiring keeps the record. */
    public function test_retiring_a_colleague_keeps_them_in_the_record(): void
    {
        $person = $this->withRole('sales-staff');

        Livewire::actingAs($this->superAdmin())->test(StaffList::class)
            ->call('toggleActive', $person->id);

        $this->assertFalse($person->fresh()->is_active);
        $this->assertDatabaseHas('users', ['id' => $person->id]);
    }

    // ---- Categories ----------------------------------------------------

    public function test_a_category_can_be_added_without_a_deploy(): void
    {
        $this->seed(FieldColorRuleSeeder::class);

        Livewire::actingAs($this->superAdmin())->test(FieldRules::class)
            ->set('categoryForm.name', 'Cufflinks')
            ->set('categoryForm.slug', 'mens-cufflinks')
            ->call('saveCategory')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('categories', ['slug' => 'mens-cufflinks', 'is_active' => true]);
    }

    /**
     * Retiring, not deleting: pieces already catalogued under a category
     * keep their record and simply stop it being offered on new ones.
     */
    public function test_retiring_a_category_keeps_it_and_stops_offering_it(): void
    {
        $this->seed(FieldColorRuleSeeder::class);

        $bracelets = Category::where('slug', 'bracelets')->firstOrFail();

        Livewire::actingAs($this->superAdmin())->test(FieldRules::class)
            ->call('toggleCategory', $bracelets->id);

        $this->assertFalse($bracelets->fresh()->is_active);
        $this->assertDatabaseHas('categories', ['slug' => 'bracelets']);
        $this->assertFalse(Category::active()->pluck('slug')->contains('bracelets'));
    }
}
