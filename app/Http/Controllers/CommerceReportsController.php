<?php

namespace App\Http\Controllers;

use App\Commerce\CommerceMode;
use App\Commerce\Payments\PaymentLedgerTotals;
use App\Commerce\Reports\CommerceReports;
use App\Commerce\Support\Currencies;
use App\Services\Audit;
use App\Support\AdminRole;
use App\Support\Permission;
use App\Support\StudioLayout;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** F9-R reports (revision 4 UI §2.7): commerce.reports reads totals; the CSV per currency needs commerce.export and is audited. */
final class CommerceReportsController
{
    public function index(Request $request, CommerceMode $mode, CommerceReports $reports): Response
    {
        abort_unless($mode->enabled() || $mode->obligations() !== [], 404);
        [$from, $to] = $this->period($request);

        $report = $reports->summary($from, $to);
        $ledger = app(PaymentLedgerTotals::class)->totals($from, $to);

        return Inertia::render('CommerceReports', StudioLayout::for($request->user(), 'commerce-reports') + [
            'report' => $report, 'ledger' => $ledger,
            'exponentsByCurrency' => collect(array_unique(array_merge(array_keys($report['currencies']), array_keys($ledger['currencies']))))->mapWithKeys(fn (string $c) => [$c => Currencies::exponent($c)]),
            'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'canExport' => AdminRole::can($request->user(), Permission::COMMERCE_EXPORT),
        ]);
    }

    public function export(Request $request, CommerceReports $reports): StreamedResponse
    {
        abort_unless(AdminRole::can($request->user(), Permission::COMMERCE_EXPORT), 403);
        $currency = (string) $request->validate(['currency' => ['required', 'string', 'regex:/^[A-Z]{3}$/']])['currency'];
        [$from, $to] = $this->period($request);
        $row = $reports->summary($from, $to)['currencies'][$currency] ?? [];
        $ledger = app(PaymentLedgerTotals::class)->totals($from, $to);
        $recorded = $ledger['currencies'][$currency] ?? null;
        $gateways = $ledger['gateways'][$currency] ?? [];
        $exponent = Currencies::exponent($currency);
        $money = fn (?int $minor) => $minor === null ? '' : number_format($minor / (10 ** $exponent), $exponent, '.', '');
        Audit::log('commerce.report.exported', null, ['currency' => $currency, 'from' => $from->toDateString(), 'to' => $to->toDateString()]);

        return response()->streamDownload(function () use ($row, $money, $currency, $recorded, $gateways): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['metric', 'value', 'currency'], escape: '');
            foreach (['gross', 'provider_orders', 'manual_orders', 'subscription_periods', 'refunds', 'disputes', 'fees', 'net', 'mrr'] as $key) {
                fputcsv($out, [$key, $money($row[$key] ?? ($key === 'refunds' || $key === 'disputes' || $key === 'fees' || $key === 'net' ? null : 0)), $currency], escape: '');
            }
            foreach (['payments', 'active_subscriptions', 'new_subscriptions', 'churned_subscriptions'] as $key) {
                fputcsv($out, [$key, (string) ($row[$key] ?? 0), ''], escape: '');
            }
            foreach ($row['churn_reasons'] ?? [] as $reason => $count) {
                fputcsv($out, ['churn_reason:'.self::safe((string) $reason), (string) $count, ''], escape: '');
            }
            foreach ($row['promotions'] ?? [] as $p) {
                fputcsv($out, ['promotion:'.self::safe($p['name']).':discount', $money($p['discount']), $currency], escape: '');
            }
            fputcsv($out, ['sandbox_ledger_complete', 'false', ''], escape: '');
            if ($recorded !== null) {
                fputcsv($out, ['sandbox_recorded_captured', $money($recorded['captured']), $currency], escape: '');
                fputcsv($out, ['sandbox_recorded_refunds', $money($recorded['refunds']), $currency], escape: '');
                fputcsv($out, ['sandbox_recorded_payments', (string) $recorded['payments'], ''], escape: '');
                fputcsv($out, ['sandbox_recorded_fees', $money($recorded['fees']), $currency], escape: '');
                fputcsv($out, ['sandbox_pending_refunds', (string) $recorded['pending_refunds'], ''], escape: '');
            }
            foreach ($gateways as $gateway => $facts) {
                fputcsv($out, ['sandbox_'.$gateway.'_recorded_captured', $money($facts['captured']), $currency], escape: '');
                fputcsv($out, ['sandbox_'.$gateway.'_recorded_payments', (string) $facts['payments'], ''], escape: '');
                fputcsv($out, ['sandbox_'.$gateway.'_recorded_fees', $money($facts['fees']), $currency], escape: '');
            }
            fclose($out);
        }, "clubarr-commerce-{$currency}-".now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Neutralises spreadsheet formulas in free text (CSV injection). */
    private static function safe(string $value): string
    {
        return in_array(substr($value, 0, 1), ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }

    /** @return array{0: Carbon, 1: Carbon} */
    private function period(Request $request): array
    {
        $data = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from']]);
        $to = isset($data['to']) ? Carbon::parse($data['to'])->endOfDay() : now()->endOfDay();
        $from = isset($data['from']) ? Carbon::parse($data['from'])->startOfDay() : $to->copy()->subDays(29)->startOfDay();

        return [$from, $to];
    }
}
