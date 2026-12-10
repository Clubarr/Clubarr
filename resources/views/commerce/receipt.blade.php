{{-- F9 receipt (revision 4 §4.9, C3): a fixed template with escaped values only; no scripts, no remote resources. --}}
<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>{{ __('Receipt') }} {{ $doc->display_number }}</title>
<style>
    :root { color-scheme: light; font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; color: #1c1c1e; }
    body { margin: 0; background: #f4f4f5; }
    main { max-width: 46rem; margin: 2rem auto; background: #fff; padding: 2.5rem; border-radius: .5rem; box-shadow: 0 1px 3px rgb(0 0 0 / .1); }
    header { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 1.5rem; margin-bottom: 2rem; }
    h1 { margin: 0 0 .25rem; font-size: 1.6rem; }
    .muted { color: #6b6b73; font-size: .9rem; }
    .address { white-space: pre-line; }
    .parties { display: grid; grid-template-columns: repeat(auto-fit, minmax(14rem, 1fr)); gap: 1.5rem; margin-bottom: 2rem; }
    h2 { font-size: .8rem; text-transform: uppercase; letter-spacing: .06em; color: #6b6b73; margin: 0 0 .4rem; }
    table { width: 100%; border-collapse: collapse; }
    th, td { text-align: left; padding: .55rem .3rem; border-bottom: 1px solid #e4e4e7; vertical-align: top; }
    td.num, th.num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
    tfoot td { border-bottom: 0; }
    tfoot tr.total td { font-weight: 700; font-size: 1.05rem; border-top: 2px solid #1c1c1e; }
    .note { margin-top: 2rem; font-size: .85rem; color: #6b6b73; }
    .print { margin-top: 1.5rem; }
    @media (max-width: 40rem) { main { margin: 0; padding: 1.25rem; border-radius: 0; } }
    @media print { body { background: #fff; } main { box-shadow: none; margin: 0; max-width: none; } .print { display: none; } }
</style>
</head>
<body>
<main>
    <header>
        <div>
            <h1>{{ __('Receipt') }}</h1>
            <div class="muted">{{ __('Number') }} {{ $doc->display_number }} · {{ $doc->issued_at->translatedFormat(__('j F Y')) }}</div>
            @if ($doc->status !== 'issued')<div class="muted">{{ __('Status') }}: {{ $doc->status }}</div>@endif
        </div>
        <div>
            <strong>{{ $doc->seller['legal_name'] ?? '' }}</strong>
            <div class="address muted">{{ $doc->seller['address'] ?? '' }}</div>
            @if (! empty($doc->seller['tax_id']))<div class="muted">{{ __('VAT/company no.') }} {{ $doc->seller['tax_id'] }}</div>@endif
            @if (! empty($doc->seller['email']))<div class="muted">{{ $doc->seller['email'] }}</div>@endif
        </div>
    </header>
    <section class="parties">
        <div>
            <h2>{{ __('Billed to') }}</h2>
            <div>{{ $buyer['name'] ?? '' }}</div>
            @if (! empty($buyer['company']))<div>{{ $buyer['company'] }}</div>@endif
            @foreach ((array) ($buyer['address'] ?? []) as $line)<div class="muted">{{ is_scalar($line) ? $line : '' }}</div>@endforeach
            @if (! empty($buyer['country']))<div class="muted">{{ $buyer['country'] }}</div>@endif
            @if (! empty($buyer['vat_id']))<div class="muted">{{ __('VAT ID') }} {{ $buyer['vat_id'] }}</div>@endif
            @if (! empty($buyer['masked']))<div class="muted">{{ __('Billing details hidden. Staff with permission to see billing details can open the full receipt.') }}</div>@endif
        </div>
        <div>
            <h2>{{ __('Reference') }}</h2>
            @if ($doc->order)<div class="muted">{{ __('Order') }} {{ $doc->order->public_id }}</div>@endif
            <div class="muted">{{ __('Currency') }} {{ $doc->currency }}</div>
        </div>
    </section>
    <table>
        <thead><tr><th>{{ __('Description') }}</th><th class="num">{{ __('Qty') }}</th><th class="num">{{ __('Price') }}</th><th class="num">{{ __('Amount') }}</th></tr></thead>
        <tbody>
        @foreach ($doc->lines_snapshot as $line)
            <tr><td>{{ $line['description'] ?? '' }}</td><td class="num">{{ (int) ($line['quantity'] ?? 1) }}</td>
                <td class="num">{{ $money((int) ($line['unit_minor'] ?? 0)) }}</td><td class="num">{{ $money((int) ($line['total_minor'] ?? 0)) }}</td></tr>
        @endforeach
        </tbody>
        <tfoot>
            @if ($doc->tax_minor !== null)
                <tr><td colspan="3">{{ __('Net') }}</td><td class="num">{{ $money($doc->net_minor) }}</td></tr>
                <tr><td colspan="3">{{ __('Tax') }} ({{ $doc->tax_treatment }})</td><td class="num">{{ $money($doc->tax_minor) }}</td></tr>
            @endif
            <tr class="total"><td colspan="3">{{ __('Total paid') }}</td><td class="num">{{ $money($doc->gross_minor) }}</td></tr>
        </tfoot>
    </table>
    <p class="note">{{ __('This is a receipt for your payment. It is not a tax invoice.') }}</p>
    <p class="print muted">{{ __('Use your browser\'s print function to save it as a PDF.') }}</p>
</main>
</body>
</html>
