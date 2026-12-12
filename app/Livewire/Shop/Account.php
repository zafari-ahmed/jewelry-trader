<?php

namespace App\Livewire\Shop;

use App\Models\Customer;
use App\Models\Order;
use App\Support\PostalAddress;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use App\Livewire\Concerns\NamesFieldsInMessages;
use Livewire\Component;

/**
 * Customer accounts run on their own guard: staff and customers are different
 * populations, and a customer must never hold a staff session.
 */
class Account extends Component
{
    use NamesFieldsInMessages;

    public string $mode = 'login';       // login | register

    public array $form = ['email' => '', 'password' => '', 'name' => '', 'password_confirmation' => ''];

    public ?string $error = null;

    public ?string $saved = null;

    /**
     * Their own delivery address.
     *
     * It was being captured at checkout and then shown back read-only, so a
     * customer who moved had no way to correct it and no way to tell anyone.
     */
    public array $address = ['street' => '', 'city' => '', 'state' => '', 'postal_code' => ''];

    public array $details = ['name' => '', 'phone' => ''];

    public function mount(): void
    {
        if ($customer = $this->customer()) {
            $this->address = PostalAddress::fromArray($customer->address)->toArray();
            $this->details = ['name' => $customer->name, 'phone' => (string) $customer->phone];
        }
    }

    /**
     * Save the customer's own name, phone and address.
     *
     * Email is deliberately not editable here: it is the account identifier
     * and the address every receipt goes to, so changing it is a different
     * conversation with its own verification.
     */
    public function saveDetails(): void
    {
        $customer = $this->customer();

        if (! $customer) {
            $this->error = 'Please sign in first.';

            return;
        }

        $this->reset('error', 'saved');

        $this->validate([
            'details.name' => ['required', 'string', 'max:255'],
            'details.phone' => ['nullable', 'string', 'max:32'],
        ] + PostalAddress::rules('address'), attributes: PostalAddress::names('address') + [
            'details.name' => 'name',
            'details.phone' => 'phone',
        ]);

        $address = PostalAddress::only($this->address);

        $customer->update([
            'name' => $this->details['name'],
            'phone' => $this->details['phone'] ?: null,
            'address' => PostalAddress::fromArray($address)->isEmpty() ? null : $address,
        ]);

        unset($this->customer);
        $this->saved = 'Your details have been saved.';
    }

    #[Computed]
    public function customer(): ?Customer
    {
        return Auth::guard('customer')->user();
    }

    #[Computed]
    public function orders()
    {
        return $this->customer
            ? Order::query()
                ->where('customer_id', $this->customer->id)
                ->whereIn('status', ['paid', 'fulfilled', 'refunded', 'partially_refunded'])
                ->with('items')
                ->latest('id')
                ->get()
            : collect();
    }

    public function login(): void
    {
        $this->reset('error');

        $credentials = $this->validate([
            'form.email' => ['required', 'email'],
            'form.password' => ['required', 'string'],
        ])['form'];

        if (! Auth::guard('customer')->attempt($credentials)) {
            throw ValidationException::withMessages(['form.email' => 'Those details do not match our records.']);
        }

        session()->regenerate();

        unset($this->customer, $this->orders);
        $this->reset('form');
    }

    public function register(): void
    {
        $this->reset('error');

        $data = $this->validate([
            'form.name' => ['required', 'string', 'max:255'],
            'form.email' => ['required', 'email', 'max:255'],
            'form.password' => ['required', 'string', 'min:8', 'confirmed'],
        ])['form'];

        $existing = Customer::where('email', $data['email'])->first();

        if ($existing?->password) {
            throw ValidationException::withMessages(['form.email' => 'An account already exists for that email.']);
        }

        // A guest who bought before keeps their order history: the record is
        // claimed rather than duplicated (docs/DECISIONS.md).
        $customer = $existing ?? new Customer(['email' => $data['email']]);
        $customer->fill(['name' => $data['name'], 'email' => $data['email']]);
        $customer->password = Hash::make($data['password']);
        $customer->save();

        Auth::guard('customer')->login($customer);
        session()->regenerate();

        unset($this->customer, $this->orders);
        $this->reset('form');
    }

    public function logout(): void
    {
        Auth::guard('customer')->logout();
        session()->invalidate();
        session()->regenerateToken();

        $this->redirectRoute('shop.home', navigate: true);
    }

    public function render()
    {
        return view('livewire.shop.account')->layout('layouts.storefront-livewire', ['title' => 'Account']);
    }
}
