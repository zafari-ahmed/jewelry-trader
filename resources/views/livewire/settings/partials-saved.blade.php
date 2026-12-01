{{--
    What happened when Save was pressed — including when nothing did.

    Every settings screen validates, but only some fields carry an @error
    line beneath them. A rule on a field without one used to fail in total
    silence: the page did not move, nothing was written, and no message
    appeared anywhere. The form looked like it had saved.

    So the failure case is reported here rather than relying on each field
    remembering to report itself. Fields that do carry their own @error line
    still show it, and this summary names the rest.
--}}
@if ($saved)
    <div class="mb-16 rounded-surface border border-status-valid bg-status-valid-badge px-18 py-11 text-body-sm text-status-valid" wire:key="saved-banner">{{ $saved }}</div>
@endif

@if ($errors->any())
    <div class="mb-16 rounded-surface border border-status-required bg-status-required-badge px-18 py-11 text-body-sm text-status-required" wire:key="save-errors">
        <div class="font-semibold">
            Nothing was saved — {{ $errors->count() }}
            {{ \Illuminate\Support\Str::plural('setting', $errors->count()) }}
            {{ $errors->count() === 1 ? 'needs' : 'need' }} correcting.
        </div>
        <ul class="mt-6 flex list-disc flex-col gap-3 pl-16">
            @foreach ($errors->all() as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    </div>
@endif
