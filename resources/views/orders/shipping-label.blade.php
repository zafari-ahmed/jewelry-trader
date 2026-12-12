<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $order->order_number }} · Shipping label</title>
    @vite(['resources/css/app.css'])
    <style>
        /*
            4x6in, the standard label roll, and the size a thermal label
            printer expects. No margin: the stock is already the right size,
            and a browser margin would shrink the address off the label.
        */
        @page { size: 4in 6in; margin: 0; }
        @media print {
            body { background: #fff; }
            .no-print { display: none !important; }
        }
    </style>
</head>
<body class="bg-ivory">
    <div class="mx-auto w-label border border-rule bg-surface px-18 py-18 print:border-0">

        {{-- Return address: small, top-left, the way a carrier expects it. --}}
        <div class="text-caption leading-snug text-ink">
            <div class="font-semibold">{{ $from['name'] }}</div>
            @foreach ($from['lines'] as $line)
                <div>{{ $line }}</div>
            @endforeach
        </div>

        <div class="mt-16 border-t border-ink pt-16">
            <div class="text-eyebrow uppercase tracking-eyebrow text-muted">Ship to</div>

            {{-- The delivery address is the one thing on here that must be
                 readable at arm's length on a sorting bench. --}}
            <div class="mt-8 text-title-lg font-semibold leading-snug text-ink">{{ $to['name'] }}</div>
            <div class="mt-6 text-body-lg leading-snug text-ink">
                @foreach ($to['lines'] as $line)
                    <div>{{ $line }}</div>
                @endforeach
            </div>
        </div>

        <div class="mt-18 flex items-end justify-between gap-14 border-t border-rule pt-14">
            <div>
                <div class="text-eyebrow uppercase tracking-eyebrow text-muted">Order</div>
                <div class="text-body font-semibold text-ink">{{ $order->order_number }}</div>
            </div>
            <div class="text-right">
                <div class="text-eyebrow uppercase tracking-eyebrow text-muted">Items</div>
                <div class="text-body font-semibold text-ink">{{ $order->items->sum('quantity') }}</div>
            </div>
        </div>

        {{--
            Deliberately not a carrier barcode. Printing something that looks
            like postage but carries none is worse than printing nothing: it
            gets handed over at a counter and refused. This is an address
            label to go under whatever postage the carrier sells you.
        --}}
        <div class="mt-14 text-caption leading-snug text-muted">
            Address label only — carrier postage is bought separately.
        </div>
    </div>

    <div class="no-print mx-auto mt-16 w-label text-center">
        <button onclick="window.print()" class="cursor-pointer rounded-surface border border-navy bg-navy px-18 py-10 text-body font-semibold text-ivory">Print label</button>
    </div>
</body>
</html>
