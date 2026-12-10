<?php

namespace App\Http\Controllers;

use App\Commerce\CommerceMode;
use App\Commerce\Invoices\CreditNote;
use App\Commerce\Invoices\Invoice;
use App\Commerce\Invoices\ReceiptPdf;
use App\Commerce\Support\Currencies;
use App\Http\Middleware\RequireRecentAuthentication;
use App\Services\Audit;
use App\Support\AdminRole;
use App\Support\Permission;
use App\Support\StudioLayout;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * F9-D2 (revision 4 §4.9, UI §2.5, C3, C6): Billing & Payments → Documents for staff (commerce.view, every
 * opened document audited), the member's own documents, and the receipt view. The receipt is served only
 * here, from a fixed template with escaped values and a CSP that forbids scripts and remote resources.
 */
final class CommerceDocumentsController
{
    public const CSP = "default-src 'none'; style-src 'unsafe-inline'; img-src data:; base-uri 'none'; form-action 'none'; frame-ancestors 'self'";

    public function index(Request $request, CommerceMode $mode): Response
    {
        abort_unless($mode->enabled() || $mode->obligations() !== [], 404);
        $query = Invoice::query()->with(['order:id,public_id,user_id', 'order.buyer:id,name,email,is_admin', 'creditNotes']);
        if (! AdminRole::full($request->user())) {
            $query->whereHas('order.buyer', fn ($b) => $b->where('is_admin', false));
        }

        return Inertia::render('CommerceDocuments', StudioLayout::for($request->user(), 'commerce-documents-list') + [
            'canHold' => AdminRole::can($request->user(), Permission::COMMERCE_LEGAL_HOLD),
            'canReveal' => AdminRole::can($request->user(), Permission::COMMERCE_SENSITIVE),
            'usesTwoFactor' => $request->user()->app_authentication_secret !== null,
            'documents' => $query->latest('id')->paginate(30)->through(fn (Invoice $d) => [
                'id' => $d->public_id, 'number' => $d->display_number, 'kind' => $d->kind, 'issuedAt' => $d->issued_at->toIso8601String(),
                'member' => CommerceOrdersController::maskedBuyer($d->order?->buyer), 'order' => $d->order?->public_id,
                'gross' => self::decimal($d->gross_minor, $d->currency), 'currency' => $d->currency, 'status' => $d->status, 'legalHold' => $d->legal_hold,
                'retentionUntil' => $d->retention_until->toDateString(), 'url' => route('filament.admin.studio.commerce.documents.show', $d->public_id),
                'pdf' => route('filament.admin.studio.commerce.documents.pdf', $d->public_id),
                'creditNotes' => $d->creditNotes->map(fn (CreditNote $n) => ['id' => $n->public_id, 'number' => $n->display_number, 'reason' => $n->reason,
                    'gross' => self::decimal($n->gross_minor, $n->currency), 'issuedAt' => $n->issued_at->toIso8601String(),
                    'url' => route('filament.admin.studio.commerce.documents.credit-note', $n->public_id)])->values(),
            ]),
        ]);
    }

    /**
     * commerce.view sees the document with the buyer masked. The buyer's details need commerce.sensitive_data
     * and a recent authentication (same rule as the order billing reveal), and that view is logged separately.
     */
    public function show(Request $request, string $document): HttpResponse
    {
        $doc = $this->visible($request)->where('public_id', $document)->firstOrFail();
        $full = $request->boolean('full') && AdminRole::can($request->user(), Permission::COMMERCE_SENSITIVE) && RequireRecentAuthentication::fresh($request);
        Audit::log($full ? 'commerce.sensitive_data.viewed' : 'commerce.document.viewed', $doc, ['document' => $doc->display_number]);

        return self::render($doc, $full ? null : self::maskedBuyer($doc->buyer_snapshot));
    }

    /** @param array<string, mixed> $buyer @return array<string, mixed> */
    private static function maskedBuyer(array $buyer): array
    {
        $parts = preg_split('/\s+/u', trim((string) ($buyer['name'] ?? '')), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return ['name' => implode(' ', array_map(fn (string $p) => mb_substr($p, 0, 1).'.', array_slice($parts, 0, 2))), 'country' => $buyer['country'] ?? null, 'masked' => true];
    }

    public function legalHold(Request $request, string $document): RedirectResponse
    {
        $doc = $this->visible($request)->where('public_id', $document)->firstOrFail();
        $doc->update(['legal_hold' => $request->boolean('hold')]);
        Audit::log('commerce.document.legal_hold', $doc, ['document' => $doc->display_number, 'hold' => $doc->legal_hold]);
        Inertia::flash('notice', $doc->legal_hold ? __('Legal hold placed.') : __('Legal hold released.'));

        return back();
    }

    /** C3: the same document as a PDF download; staff get the masked buyer unless sensitive + recent authentication. */
    public function pdf(Request $request, string $document): HttpResponse
    {
        $doc = $this->visible($request)->where('public_id', $document)->firstOrFail();
        $full = $request->boolean('full') && AdminRole::can($request->user(), Permission::COMMERCE_SENSITIVE) && RequireRecentAuthentication::fresh($request);
        Audit::log($full ? 'commerce.sensitive_data.viewed' : 'commerce.document.viewed', $doc, ['document' => $doc->display_number, 'format' => 'pdf']);

        return self::download($doc, $full ? null : self::maskedBuyer($doc->buyer_snapshot));
    }

    public function minePdf(Request $request, string $document): HttpResponse
    {
        return self::download(Invoice::query()->where('public_id', $document)->where('user_id', $request->user()->id)->firstOrFail());
    }

    /** @param ?array<string, mixed> $buyer */
    private static function download(Invoice $doc, ?array $buyer = null): HttpResponse
    {
        return response(app(ReceiptPdf::class)->render($doc, $buyer), 200, [
            'Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="receipt-'.$doc->display_number.'.pdf"',
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff', 'Referrer-Policy' => 'no-referrer',
        ]);
    }

    /** A credit note for staff: same visibility, masking and audit rules as the receipt it credits. */
    public function creditNote(Request $request, string $note): HttpResponse
    {
        $doc = CreditNote::query()->with('invoice')->where('public_id', $note)
            ->whereHas('invoice', fn ($q) => $q->whereIn('id', $this->visible($request)->select('id')))->firstOrFail();
        $full = $request->boolean('full') && AdminRole::can($request->user(), Permission::COMMERCE_SENSITIVE) && RequireRecentAuthentication::fresh($request);
        Audit::log($full ? 'commerce.sensitive_data.viewed' : 'commerce.document.viewed', $doc, ['document' => $doc->display_number]);

        return response()->view('commerce.credit-note', ['note' => $doc, 'buyer' => $full ? $doc->buyer_snapshot : self::maskedBuyer($doc->buyer_snapshot),
            'money' => self::formatter($doc->currency)])
            ->header('Content-Security-Policy', self::CSP)->header('X-Content-Type-Options', 'nosniff')
            ->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    /** The member's own credit note (HTML view, same template rules as the receipt). */
    public function mineCreditNote(Request $request, string $note): HttpResponse
    {
        $doc = CreditNote::query()->with('invoice')->where('public_id', $note)->where('user_id', $request->user()->id)->firstOrFail();

        return response()->view('commerce.credit-note', ['note' => $doc, 'buyer' => $doc->buyer_snapshot, 'money' => self::formatter($doc->currency)])
            ->header('Content-Security-Policy', self::CSP)->header('X-Content-Type-Options', 'nosniff')
            ->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    private static function formatter(string $currency): \Closure
    {
        $exponent = Currencies::exponent($currency);

        return fn (int $minor) => number_format($minor / (10 ** $exponent), $exponent, '.', '').' '.$currency;
    }

    /** The member's own document. */
    public function mine(Request $request, string $document): HttpResponse
    {
        $doc = Invoice::query()->where('public_id', $document)->where('user_id', $request->user()->id)->firstOrFail();

        return self::render($doc);
    }

    /** @param ?array<string, mixed> $buyer the buyer block to print; the full snapshot when null */
    public static function render(Invoice $doc, ?array $buyer = null): HttpResponse
    {
        $doc->loadMissing('order:id,public_id');
        $exponent = Currencies::exponent($doc->currency);
        $money = fn (int $minor) => number_format($minor / (10 ** $exponent), $exponent, '.', '').' '.$doc->currency;

        return response()->view('commerce.receipt', ['doc' => $doc, 'buyer' => $buyer ?? $doc->buyer_snapshot, 'money' => $money])
            ->header('Content-Security-Policy', self::CSP)->header('X-Content-Type-Options', 'nosniff')
            ->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public static function decimal(int $minor, string $currency): string
    {
        $exponent = Currencies::exponent($currency);

        return number_format($minor / (10 ** $exponent), $exponent, '.', '');
    }

    /** @return Builder<Invoice> */
    private function visible(Request $request)
    {
        $query = Invoice::query();
        if (! AdminRole::full($request->user())) {
            $query->whereHas('order.buyer', fn ($b) => $b->where('is_admin', false));
        }

        return $query;
    }
}
