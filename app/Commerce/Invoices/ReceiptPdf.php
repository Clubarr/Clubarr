<?php

namespace App\Commerce\Invoices;

use App\Commerce\Support\Currencies;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\File;

/**
 * C3 (owner-approved 2026-12-10, Clubarr-dev #37): receipts rendered to PDF with Dompdf, hardened:
 * no remote fetching, no PHP, no JavaScript; local file access limited (chroot) to the bundled DejaVu fonts
 * and Clubarr's own font cache; only our fixed Blade template with escaped values is rendered, never HTML
 * from users. DejaVu Sans covers Latin (incl. extended), Greek, Cyrillic and more; CJK is not covered.
 */
final class ReceiptPdf
{
    /** @param ?array<string, mixed> $buyer the buyer block to print; the full snapshot when null */
    public function render(Invoice $doc, ?array $buyer = null): string
    {
        $doc->loadMissing('order:id,public_id');
        $exponent = Currencies::exponent($doc->currency);
        $money = fn (int $minor) => number_format($minor / (10 ** $exponent), $exponent, '.', '').' '.$doc->currency;
        $html = view('commerce.receipt-pdf', ['doc' => $doc, 'buyer' => $buyer ?? $doc->buyer_snapshot, 'money' => $money])->render();

        $dompdf = new Dompdf(self::options());
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4');
        $dompdf->render();

        return (string) $dompdf->output();
    }

    public static function options(): Options
    {
        $cache = storage_path('framework/dompdf');
        File::ensureDirectoryExists($cache, 0700);
        $fonts = base_path('vendor/dompdf/dompdf/lib/fonts');

        return (new Options)
            ->setIsRemoteEnabled(false)
            ->setIsPhpEnabled(false)
            ->setIsJavascriptEnabled(false)
            ->setIsHtml5ParserEnabled(true)
            ->setAllowedProtocols(['file://' => ['rules' => []]])
            ->setChroot([$fonts, $cache])
            ->setFontDir($cache)
            ->setFontCache($cache)
            ->setTempDir($cache)
            ->setDefaultFont('DejaVu Sans')
            ->setDpi(96);
    }
}
