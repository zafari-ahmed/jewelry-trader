<?php

namespace App\Livewire\Admin;

use App\Livewire\Concerns\NamesFieldsInMessages;
use App\Models\Location;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Spatie\Permission\Models\Role;

/**
 * The people, and what each of them may do.
 *
 * Six roles were seeded from the start and there was no way to put anyone
 * in one of them: the only account that could exist was the Super Admin
 * made from the command line. The role model was real and entirely
 * unreachable, which is a strange thing to hand someone and call finished.
 *
 * Two safeguards are built in rather than left to care:
 *
 *  - Nobody can lock themselves out. You cannot retire your own account or
 *    take away your own last administrative role, because the person most
 *    likely to do it by accident is the one person who cannot be rescued by
 *    anybody else.
 *  - Nobody can hand out more than they hold. Only a Super Admin can make a
 *    Super Admin, so manage-users is a way to staff a shop, not a way to
 *    promote yourself.
 */
class StaffList extends Component
{
    use NamesFieldsInMessages;
    use WithPagination;

    #[Url]
    public string $search = '';

    public ?int $editingId = null;

    public array $form = [
        'name' => '', 'email' => '', 'job_title' => '',
        'location_id' => '', 'role' => '', 'show_name_publicly' => false,
    ];

    /** Only ever written, never read back into the form (rule 3.2). */
    public string $password = '';

    public ?string $flash = null;

    public function mount(): void
    {
        $this->authorize('manage-users');
    }

    public function edit(int $id): void
    {
        $this->authorize('manage-users');

        $user = User::findOrFail($id);

        $this->editingId = $user->id;
        $this->password = '';
        $this->form = [
            'name' => $user->name,
            'email' => $user->email,
            'job_title' => (string) $user->job_title,
            'location_id' => (string) $user->location_id,
            'role' => (string) $user->getRoleNames()->first(),
            'show_name_publicly' => (bool) $user->show_name_publicly,
        ];
    }

    public function cancel(): void
    {
        $this->reset(['editingId', 'form', 'password']);
    }

    public function save(): void
    {
        $this->authorize('manage-users');

        $editing = $this->editingId ? User::findOrFail($this->editingId) : null;

        $data = $this->validate([
            'form.name' => ['required', 'string', 'max:255'],
            'form.email' => ['required', 'email', 'max:255', 'unique:users,email'.($editing ? ','.$editing->id : '')],
            'form.job_title' => ['nullable', 'string', 'max:120'],
            'form.location_id' => ['nullable', 'exists:locations,id'],
            'form.role' => ['required', 'string', 'exists:roles,name'],
            'form.show_name_publicly' => ['boolean'],

            // Required for somebody new, optional when editing — an empty box
            // on an existing account means "leave their password alone", the
            // same contract the settings screens use for stored secrets.
            'password' => [$editing ? 'nullable' : 'required', 'string', PasswordRule::default()],
        ], attributes: [
            'form.name' => 'name',
            'form.email' => 'email',
            'form.job_title' => 'job title',
            'form.location_id' => 'location',
            'form.role' => 'role',
            'password' => 'password',
        ])['form'];

        if (! $this->mayGrant($data['role'])) {
            $this->addError('form.role', 'Only a Super Admin can give somebody the Super Admin role.');

            return;
        }

        if ($editing && $editing->id === Auth::id() && ! $this->keepsOwnAccess($data['role'])) {
            $this->addError('form.role', 'You cannot remove your own access — ask another administrator to do it.');

            return;
        }

        $attributes = [
            'name' => $data['name'],
            'email' => $data['email'],
            'job_title' => $data['job_title'] ?: null,
            'location_id' => $data['location_id'] ?: null,
            'show_name_publicly' => (bool) $data['show_name_publicly'],
        ];

        // The model casts `password` to `hashed`, so the plain value is
        // handed over and hashed once on the way in. Hashing it here as well
        // would store a hash of a hash, and the account would be unable to
        // sign in with the password its owner was given.
        if ($editing) {
            $editing->update($attributes);

            if ($this->password !== '') {
                $editing->password = $this->password;
                $editing->save();
            }
        } else {
            // The column is NOT NULL, so it goes in with the row rather than
            // a moment after it: no window in which the account exists and
            // cannot be signed into.
            $editing = User::create($attributes + [
                'is_active' => true,
                'password' => $this->password,
            ]);
        }

        $editing->syncRoles([$data['role']]);

        $this->cancel();
        $this->flash = "{$attributes['name']} saved.";
    }

    /**
     * Retire an account rather than delete it.
     *
     * Their name is on orders, approvals and commission records, and those
     * have to keep making sense for seven years. Retiring stops the sign-in
     * and leaves the history intact.
     */
    public function toggleActive(int $id): void
    {
        $this->authorize('manage-users');

        $user = User::findOrFail($id);

        if ($user->id === Auth::id()) {
            $this->addError('form.name', 'You cannot retire your own account.');

            return;
        }

        $user->update(['is_active' => ! $user->is_active]);

        $this->flash = $user->is_active
            ? "{$user->name} can sign in again."
            : "{$user->name} is retired and can no longer sign in.";
    }

    /** Only a Super Admin may create another one. */
    private function mayGrant(string $role): bool
    {
        return $role !== \Database\Seeders\RolesAndPermissionsSeeder::SUPER_ADMIN
            || Auth::user()?->hasRole(\Database\Seeders\RolesAndPermissionsSeeder::SUPER_ADMIN);
    }

    /** Would this role still let the current user manage people afterwards? */
    private function keepsOwnAccess(string $role): bool
    {
        return Role::findByName($role)->hasPermissionTo('manage-users');
    }

    public function render()
    {
        return view('livewire.admin.staff-list', [
            'staff' => User::query()
                ->with('location')
                ->when($this->search, fn ($q) => $q->where(fn ($w) => $w
                    ->where('name', 'like', "%{$this->search}%")
                    ->orWhere('email', 'like', "%{$this->search}%")))
                ->orderByDesc('is_active')
                ->orderBy('name')
                ->paginate(15),
            'roles' => Role::query()->orderBy('name')->get(),
            'locations' => Location::query()->active()->orderBy('name')->get(),
        ])->layout('layouts.admin-livewire', [
            'title' => 'Staff',
            'heading' => 'Staff',
            'subheading' => User::where('is_active', true)->count().' active · roles decide what each person may do',
        ]);
    }
}
