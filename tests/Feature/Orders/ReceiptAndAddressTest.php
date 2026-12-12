<?php

namespace Tests\Feature\Orders;

use App\Livewire\Customers\CustomerList;
use App\Livewire\Shop\Account;
use App\Mail\ReceiptMail;
use App\Models\Customer;
use App\Models\Location;
use App\Models\Order;
use App\Models\User;
use App\Services\Orders\ReceiptSender;
use App\Support\PostalAddress;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Receipts, and the address they are posted to.
 *
 * Both were reported from the shop after real use: no customer ever received
 * a receipt from a web sale, and the address a customer typed at checkout
 * could be seen by nobody and edited by no one, including the customer who
 * typed it.
 */
class ReceiptAndAddressTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(SettingsSeeder::class);

        // The label is fetched over HTTP, so the two-factor middleware is
        // in the way — Livewire::test() would have skipped it entirely.
        \App\Models\Setting::set('security.mfa_required_roles', []);
    }

    private function superAdmin(): User
    {
        $user = User::factory()->create();
        $user->assignRole(RolesAndPermissionsSeeder::SUPER_ADMIN);

        return $user->fresh();
    }

    private function paidOrder(?Customer $customer = null): Order
    {
        return Order::factory()->create([
            'customer_id' => ($customer ?? Customer::factory()->create())->id,
            'location_id' => Location::factory()->create()->id,
            'status' => 'paid',
        ]);
    }

    // ---- Receipts ----------------------------------------------------

    public function test_a_receipt_is_queued_for_a_paid_order(): void
    {
        Mail::fake();

        $this->assertTrue(app(ReceiptSender::class)->send($this->paidOrder()));

        Mail::assertQueued(ReceiptMail::class);
    }

    /** Queued, not sent inline: nobody at a counter waits on a mail server. */
    public function test_the_receipt_is_queued_rather_than_sent_inline(): void
    {
        Mail::fake();

        app(ReceiptSender::class)->send($this->paidOrder());

        Mail::assertNothingSent();
        Mail::assertQueued(ReceiptMail::class);
    }

    public function test_an_order_with_no_customer_email_is_skipped_quietly(): void
    {
        Mail::fake();

        $order = $this->paidOrder(Customer::factory()->create(['email' => null]));

        $this->assertFalse(app(ReceiptSender::class)->send($order));
        $this->assertFalse(app(ReceiptSender::class)->canSend($order));
        Mail::assertNothingQueued();
    }

    /**
     * The money is already taken. A mail server that refuses the message
     * must not throw into a completed sale.
     */
    public function test_a_mail_failure_never_escapes_into_a_completed_sale(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('smtp is down'));

        $order = $this->paidOrder();

        $this->assertFalse(app(ReceiptSender::class)->send($order));
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'receipt.failed',
            'auditable_id' => $order->id,
        ]);
    }

    public function test_sending_a_receipt_is_recorded_in_the_audit_trail(): void
    {
        Mail::fake();

        $order = $this->paidOrder();
        app(ReceiptSender::class)->send($order);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'receipt.sent',
            'auditable_id' => $order->id,
            'category' => 'financial',
        ]);
    }

    // ---- Addresses ---------------------------------------------------

    public function test_an_admin_can_read_the_address_a_customer_typed_at_checkout(): void
    {
        Customer::factory()->create([
            'name' => 'Kayla Mills',
            'address' => ['street' => '114 Pine Street', 'city' => 'Pasadena', 'state' => 'CA', 'postal_code' => '91101'],
        ]);

        Livewire::actingAs($this->superAdmin())->test(CustomerList::class)
            ->assertSee('114 Pine Street')
            ->assertSee('Pasadena, CA 91101');
    }

    public function test_an_admin_can_edit_a_customer_address(): void
    {
        $customer = Customer::factory()->create(['address' => null]);

        Livewire::actingAs($this->superAdmin())->test(CustomerList::class)
            ->call('edit', $customer->id)
            ->set('address.street', '8 Orchard Lane')
            ->set('address.city', 'Ventura')
            ->set('address.state', 'CA')
            ->set('address.postal_code', '93001')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('8 Orchard Lane', $customer->fresh()->address['street']);
    }

    /** A blank address is stored as nothing, not four empty strings. */
    public function test_an_untouched_address_is_not_written_as_empty_strings(): void
    {
        Livewire::actingAs($this->superAdmin())->test(CustomerList::class)
            ->set('form.name', 'Walk-in Customer')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertNull(Customer::where('name', 'Walk-in Customer')->first()->address);
    }

    public function test_a_two_letter_state_is_required_because_tax_is_chosen_by_it(): void
    {
        Livewire::actingAs($this->superAdmin())->test(CustomerList::class)
            ->set('form.name', 'Jason Mills')
            ->set('address.street', '9 Hill Road')
            ->set('address.city', 'Fresno')
            ->set('address.state', 'California')
            ->set('address.postal_code', '93701')
            ->call('save')
            ->assertHasErrors('address.state');
    }

    public function test_a_customer_can_edit_their_own_address(): void
    {
        $customer = Customer::factory()->create([
            'address' => ['street' => 'Old Street', 'city' => 'Fresno', 'state' => 'CA', 'postal_code' => '93701'],
        ]);

        Livewire::actingAs($customer, 'customer')->test(Account::class)
            ->assertSet('address.street', 'Old Street')
            ->set('address.street', '22 New Avenue')
            ->call('saveDetails')
            ->assertHasNoErrors();

        $this->assertSame('22 New Avenue', $customer->fresh()->address['street']);
    }

    /** The account identifier is not editable from the account page. */
    public function test_a_customer_cannot_change_their_own_email_here(): void
    {
        $customer = Customer::factory()->create(['email' => 'kayla@example.com']);

        Livewire::actingAs($customer, 'customer')->test(Account::class)
            ->set('details.name', 'Kayla M')
            ->call('saveDetails');

        $this->assertSame('kayla@example.com', $customer->fresh()->email);
    }

    // ---- Shipping label ----------------------------------------------

    public function test_a_web_order_with_an_address_produces_a_printable_label(): void
    {
        $customer = Customer::factory()->create([
            'name' => 'Jason Mills',
            'address' => ['street' => '114 Pine Street', 'city' => 'Pasadena', 'state' => 'CA', 'postal_code' => '91101'],
        ]);

        $order = $this->paidOrder($customer);

        $this->actingAs($this->superAdmin())
            ->get(route('admin.orders.shipping-label', $order))
            ->assertOk()
            ->assertSee('Jason Mills')
            ->assertSee('114 Pine Street')
            ->assertSee('Pasadena, CA 91101')
            // It is an address label, and must not be mistaken for postage.
            ->assertSee('carrier postage is bought separately');
    }

    public function test_an_order_with_no_address_has_no_label_to_print(): void
    {
        $order = $this->paidOrder(Customer::factory()->create(['address' => null]));

        $this->actingAs($this->superAdmin())
            ->get(route('admin.orders.shipping-label', $order))
            ->assertNotFound();
    }

    // ---- The shared address shape -------------------------------------

    public function test_an_address_reads_the_way_it_belongs_on_an_envelope(): void
    {
        $address = PostalAddress::fromArray([
            'street' => '114 Pine Street', 'city' => 'Pasadena', 'state' => 'ca', 'postal_code' => '91101',
        ]);

        $this->assertSame(['114 Pine Street', 'Pasadena, CA 91101'], $address->lines());
        $this->assertFalse($address->isEmpty());
    }

    public function test_a_partial_address_does_not_produce_stray_punctuation(): void
    {
        $this->assertSame(['Pasadena, CA'], PostalAddress::fromArray(['city' => 'Pasadena', 'state' => 'CA'])->lines());
        $this->assertSame(['9 Hill Road'], PostalAddress::fromArray(['street' => '9 Hill Road'])->lines());
        $this->assertTrue(PostalAddress::fromArray([])->isEmpty());
        $this->assertTrue(PostalAddress::fromArray(['street' => '  '])->isEmpty());
    }
}
