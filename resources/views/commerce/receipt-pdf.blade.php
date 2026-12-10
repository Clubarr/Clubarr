{{-- C3 receipt PDF: a fixed template with escaped values only, rendered by hardened Dompdf (tables, no remote resources). --}}
<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
<meta charset="utf-8">
<title>{{ __('Receipt') }} {{ $doc->display_number }}</title>
<style>
    body { font-family: "DejaVu Sans", sans-serif; font-size: 10pt; color: #1c1c1e; }
    h1 { font-size: 18pt; margin: 0 0 4pt; }
    .muted { color: #6b6b73; font-size: 9pt; }
    .head td, .parties td { vertical-align: top; width: 50%; padding: 0 0 12pt; }
    h2 { font-size: 8pt; text-transform: uppercase; color: #6b6b73; margin: 0 0 3pt; }
    table { width: 100%; border-collapse: collapse; }
    .lines th, .lines td { text-align: left; padding: 5pt 3pt; border-bottom: 1px solid #e4e4e7; }
    .lines .num { text-align: right; white-space: nowrap; }
    .lines tr.total td { font-weight: bold; border-top: 1.5pt solid #1c1c1e; border-bottom: 0; }
    .note { margin-top: 18pt; font-size: 8.5pt; color: #6b6b73; }
</style>
</head>
<body>
<table class="head"><tr>
    <td><h1>{{ __('Receipt') }}</h1><div class="muted">{{ __('Number') }} {{ $doc->display_number }} · {{ $doc->issued_at->translatedFormat(__('j F Y')) }}</div>
        @if ($doc->status !== 'issued')<div class="muted">{{ __('Status') }}: {{ $doc->status }}</div>@endif</td>
    <td><strong>{{ $doc->seller['legal_name'] ?? '' }}</strong>
        @foreach (preg_split('/\R/', (string) ($doc->seller['address'] ?? '')) as $line)<div class="muted">{{ $line }}</div>@endforeach
        @if (! empty($doc->seller['tax_id']))<div class="muted">{{ __('VAT/company no.') }} {{ $doc->seller['tax_id'] }}</div>@endif
        @if (! empty($doc->seller['email']))<div class="muted">{{ $doc->seller['email'] }}</div>@endif</td>
</tr></table>
<table class="parties"><tr>
    <td><h2>{{ __('Billed to') }}</h2><div>{{ $buyer['name'] ?? '' }}</div>
        @if (! empty($buyer['company']))<div>{{ $buyer['company'] }}</div>@endif
        @foreach ((array) ($buyer['address'] ?? []) as $line)<div class="muted">{{ is_scalar($line) ? $line : '' }}</div>@endforeach
        @if (! empty($buyer['country']))<div class="muted">{{ $buyer['country'] }}</div>@endif
        @if (! empty($buyer['vat_id']))<div class="muted">{{ __('VAT ID') }} {{ $buyer['vat_id'] }}</div>@endif
        @if (! empty($buyer['masked']))<div class="muted">{{ __('Billing details hidden. Staff with permission to see billing details can open the full receipt.') }}</div>@endif</td>
    <td><h2>{{ __('Reference') }}</h2>@if ($doc->order)<div class="muted">{{ __('Order') }} {{ $doc->order->public_id }}</div>@endif
        <div class="muted">{{ __('Currency') }} {{ $doc->currency }}</div></td>
</tr></table>
<table class="lines">
    <thead><tr><th>{{ __('Description') }}</th><th class="num">{{ __('Qty') }}</th><th class="num">{{ __('Price') }}</th><th class="num">{{ __('Amount') }}</th></tr></thead>
    <tbody>
    @foreach ($doc->lines_snapshot as $line)
        <tr><td>{{ $line['description'] ?? '' }}</td><td class="num">{{ (int) ($line['quantity'] ?? 1) }}</td>
            <td class="num">{{ $money((int) ($line['unit_minor'] ?? 0)) }}</td><td class="num">{{ $money((int) ($line['total_minor'] ?? 0)) }}</td></tr>
    @endforeach
    @if ($doc->tax_minor !== null)
        <tr><td colspan="3">{{ __('Net') }}</td><td class="num">{{ $money($doc->net_minor) }}</td></tr>
        <tr><td colspan="3">{{ __('Tax') }} ({{ $doc->tax_treatment }})</td><td class="num">{{ $money($doc->tax_minor) }}</td></tr>
    @endif
        <tr class="total"><td colspan="3">{{ __('Total paid') }}</td><td class="num">{{ $money($doc->gross_minor) }}</td></tr>
    </tbody>
</table>
<p class="note">{{ __('This is a receipt for your payment. It is not a tax invoice.') }}</p>
</body>
</html>
