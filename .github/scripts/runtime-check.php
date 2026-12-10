<?php

/*
 * Runtime check for a built image, run with the image's own PHP (used under QEMU for linux/arm64):
 * required extensions, including dom and mbstring for receipt PDFs, and, when the image ships Dompdf
 * (Commerce, 1.1 and later), a real PDF render with the same hardened options as App\Commerce\Invoices\ReceiptPdf:
 * no remote fetching, no PHP, no JavaScript, file access limited to the bundled fonts, Unicode text.
 * Usage: php runtime-check.php [app dir, default /app]
 */

$app = rtrim($argv[1] ?? '/app', '/');
$fail = static function (string $message): never {
    fwrite(STDERR, "runtime-check: {$message}".PHP_EOL);
    exit(1);
};

foreach (['pdo_sqlite', 'pdo_mysql', 'pdo_pgsql', 'openssl', 'sodium', 'intl', 'dom', 'mbstring'] as $ext) {
    if (! extension_loaded($ext)) {
        $fail("missing extension {$ext}");
    }
}
echo 'Extensions present (incl. dom, mbstring)', PHP_EOL;

$fonts = $app.'/vendor/dompdf/dompdf/lib/fonts';
if (! is_dir($fonts)) {
    echo 'This image ships no Dompdf; PDF render not applicable', PHP_EOL;
    exit(0);
}
require $app.'/vendor/autoload.php';

$cache = sys_get_temp_dir().'/clubarr-dompdf-check-'.getmypid();
if (! is_dir($cache) && ! mkdir($cache, 0700, true)) {
    $fail('cannot create the font cache');
}
$options = (new Dompdf\Options)
    ->setIsRemoteEnabled(false)->setIsPhpEnabled(false)->setIsJavascriptEnabled(false)->setIsHtml5ParserEnabled(true)
    ->setAllowedProtocols(['file://' => ['rules' => []]])->setChroot([$fonts, $cache])
    ->setFontDir($cache)->setFontCache($cache)->setTempDir($cache)->setDefaultFont('DejaVu Sans');
$text = htmlspecialchars('Kvittering · Åse Łukasz Müller Ωmega Жанна ğ ß — 125.00 DKK <img src="http://127.0.0.1:9/x">', ENT_QUOTES, 'UTF-8');
$dompdf = new Dompdf\Dompdf($options);
$dompdf->loadHtml('<!doctype html><html><head><meta charset="utf-8"><style>body{font-family:"DejaVu Sans"}</style></head><body><h1>'.$text.'</h1><table><tr><td>'.$text.'</td></tr></table></body></html>', 'UTF-8');
$dompdf->setPaper('A4');
$started = microtime(true);
$dompdf->render();
$pdf = (string) $dompdf->output();
$seconds = microtime(true) - $started;

if (! str_starts_with($pdf, '%PDF-') || strlen($pdf) < 1_000) {
    $fail('the PDF render produced no valid PDF');
}
if (! str_contains($pdf, 'DejaVuSans')) {
    $fail('the bundled Unicode font was not embedded');
}
if ($seconds > 60) {
    $fail(sprintf('the PDF render took %.1f s', $seconds));
}
printf('PDF render passed (%d bytes, %.2f s, %s)'.PHP_EOL, strlen($pdf), $seconds, php_uname('m'));
