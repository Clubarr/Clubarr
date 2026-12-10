{{-- F9 credit note: a fixed template with escaped values only; no scripts, no remote resources. --}}
<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>{{ __('Credit note') }} {{ $note->display_number }}</title>
<style>
    :root { color-scheme: light; font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; color: #1c1c1e; }
    body { margin: 0; background: #f4f4f5; }
    main { max-width: 46rem; margin: 2rem auto; background: #fff; padding: 2.5rem; border-radius: .5rem; box-shadow: 0 1px 3px rgb(0 0 0 / .1); }
    h1 { margin: 0 0 .25rem; font-size: 1.6rem; }
    .muted { color: #6b6b73; font-size: .9rem; }
    .address { white-space: pre-line; }
    dl { display: grid; grid-template-columns: max-content 1fr; gap: .4rem 1.5rem; margin: 1.5rem 0; }
    dd { margin: 0; }
    .total { font-weight: 700; }
    @media (max-width: 40rem) { main { margin: 0; padding: 1.25rem; border-radius: 0; } dl { grid-template-columns: 1fr; } }
    @media print { body { background: #fff; } main { box-shadow: none; margin: 0; max-width: none; } }
</style>
</head>
<body>
<main>
    <h1>{{ __('Credit note') }}</h1>
    <div class="muted">{{ __('Number') }} {{ $note->display_number }} · {{ $note->issued_at->translatedFormat(__('j F Y')) }}</div>
    <p><strong>{{ $note->seller['legal_name'] ?? '' }}</strong><br><span class="address muted">{{ $note->seller['address'] ?? '' }}</span></p>
    <dl>
        <dt>{{ __('Billed to') }}</dt><dd>{{ $buyer['name'] ?? '' }}@if (! empty($buyer['masked']))<br><span class="muted">{{ __('Billing details hidden. Staff with permission to see billing details can open the full receipt.') }}</span>@endif</dd>
        <dt>{{ __('Credits receipt') }}</dt><dd>{{ $note->invoice->display_number }}</dd>
        <dt>{{ __('Reason') }}</dt><dd>{{ $note->reason }}</dd>
        @if ($note->tax_minor !== null)
            <dt>{{ __('Net') }}</dt><dd>{{ $money($note->net_minor) }}</dd>
            <dt>{{ __('Tax') }}</dt><dd>{{ $money($note->tax_minor) }}</dd>
        @endif
        <dt class="total">{{ __('Total credited') }}</dt><dd class="total">{{ $money($note->gross_minor) }}</dd>
    </dl>
    <p class="muted">{{ __('This credit note reduces the amount on the receipt above.') }}</p>
</main>
</body>
</html>
