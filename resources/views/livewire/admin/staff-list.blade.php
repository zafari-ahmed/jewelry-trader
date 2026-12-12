@php
    $cols = '1.5fr 1.2fr 1fr 1fr 0.8fr';
@endphp
<div class="flex flex-col gap-18">
    @if ($flash)
        <div class="rounded-surface border border-status-valid bg-status-valid-badge px-18 py-11 text-body-sm text-status-valid">{{ $flash }}</div>
    @endif

    @if ($errors->any())
        <div class="rounded-surface border border-status-required bg-status-required-badge px-18 py-11 text-body-sm text-status-required">
            <div class="font-semibold">This could not be saved.</div>
            <ul class="mt-6 flex list-disc flex-col gap-3 pl-16">
                @foreach ($errors->all() as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="flex flex-wrap items-center gap-10">
        <x-ui.input wire:model.live.debounce.300ms="search" placeholder="Search name or email…" class="w-230" />
    </div>

    <div class="grid gap-16 xl:grid-split">
        <div class="flex flex-col gap-16">
            <x-ui.table>
                <x-ui.table-row head :cols="$cols">
                    <div>Name</div><div>Role</div><div>Location</div><div>Status</div><div>Actions</div>
                </x-ui.table-row>

                @foreach ($staff as $person)
                    <x-ui.table-row :cols="$cols" wire:key="staff-{{ $person->id }}">
                        <div>
                            <div class="font-semibold {{ $person->is_active ? '' : 'text-muted line-through' }}">{{ $person->name }}</div>
                            <div class="mt-3 text-caption text-muted">{{ $person->email }}</div>
                            @if ($person->job_title)
                                <div class="text-caption text-muted">{{ $person->job_title }}</div>
                            @endif
                        </div>
                        <div class="text-caption-lg">{{ $person->getRoleNames()->map(fn ($r) => str($r)->headline())->implode(', ') ?: '—' }}</div>
                        <div class="text-caption-lg">{{ $person->location?->name ?? 'All locations' }}</div>
                        <div>
                            <x-ui.badge :variant="$person->is_active ? 'listed' : 'draft'">{{ $person->is_active ? 'Active' : 'Retired' }}</x-ui.badge>
                        </div>
                        <div class="flex gap-10">
                            <button type="button" wire:click="edit({{ $person->id }})" class="cursor-pointer text-meta hover:text-gold">Edit</button>
                            <button type="button" wire:click="toggleActive({{ $person->id }})"
                                class="cursor-pointer text-meta text-muted hover:text-ink">{{ $person->is_active ? 'Retire' : 'Restore' }}</button>
                        </div>
                    </x-ui.table-row>
                @endforeach
            </x-ui.table>

            <div>{{ $staff->links() }}</div>
        </div>

        <x-ui.card :title="$editingId ? 'Edit person' : 'Add a person'">
            <form wire:submit="save" class="flex flex-col gap-14">
                <div>
                    <label class="mb-5 block text-label font-semibold">Name<span class="text-status-required">*</span></label>
                    <x-ui.input wire:model="form.name" :status="$errors->has('form.name') ? 'red' : null" />
                </div>

                <div>
                    <label class="mb-5 block text-label font-semibold">Email<span class="text-status-required">*</span></label>
                    <x-ui.input wire:model="form.email" type="email" :status="$errors->has('form.email') ? 'red' : null" />
                    <div class="mt-4 text-caption text-muted">They sign in with this.</div>
                </div>

                <div>
                    <label class="mb-5 block text-label font-semibold">Job title</label>
                    <x-ui.input wire:model="form.job_title" placeholder="Sales associate" />
                </div>

                <div>
                    <label class="mb-5 block text-label font-semibold">Role<span class="text-status-required">*</span></label>
                    <x-ui.select wire:model="form.role" :status="$errors->has('form.role') ? 'red' : null">
                        <option value="">Choose a role…</option>
                        @foreach ($roles as $role)
                            <option value="{{ $role->name }}">{{ str($role->name)->headline() }}</option>
                        @endforeach
                    </x-ui.select>
                    <div class="mt-4 text-caption text-muted">What they may do is set per role in Roles &amp; Permissions.</div>
                </div>

                <div>
                    <label class="mb-5 block text-label font-semibold">Location</label>
                    <x-ui.select wire:model="form.location_id">
                        <option value="">All locations</option>
                        @foreach ($locations as $location)
                            <option value="{{ $location->id }}">{{ $location->name }}</option>
                        @endforeach
                    </x-ui.select>
                    <div class="mt-4 text-caption text-muted">
                        Unless their role carries <span class="font-mono">view-all-locations</span>, this is the only
                        stock they will see.
                    </div>
                </div>

                <div>
                    {{-- The space before @unless matters: Blade only reads a
                         directive when a non-word character precedes the @,
                         so "Password@unless" is plain text and leaves the
                         @endunless below dangling. --}}
                    <label class="mb-5 block text-label font-semibold">
                        Password @unless ($editingId)<span class="text-status-required">*</span>@endunless
                    </label>
                    <x-ui.input wire:model="password" type="password"
                        :placeholder="$editingId ? 'Leave blank to keep their current password' : ''"
                        :status="$errors->has('password') ? 'red' : null" />
                    <div class="mt-4 text-caption text-muted">
                        Stored hashed and never shown again, here or anywhere else. Hand it over in person and ask
                        them to change it once they are in.
                    </div>
                </div>

                <label class="flex items-start gap-10 text-body-sm">
                    <input type="checkbox" wire:model="form.show_name_publicly" class="mt-3 size-16 accent-navy">
                    <span>
                        Show their name on the shop
                        <span class="mt-3 block text-caption text-muted">Off by default: staff names are internal unless someone chooses otherwise.</span>
                    </span>
                </label>

                <div class="flex flex-wrap gap-9 border-t border-rule pt-15">
                    <x-ui.button type="submit" variant="primary">{{ $editingId ? 'Save person' : 'Add person' }}</x-ui.button>
                    @if ($editingId)
                        <x-ui.button type="button" wire:click="cancel">Cancel</x-ui.button>
                    @endif
                </div>
            </form>
        </x-ui.card>
    </div>
</div>
