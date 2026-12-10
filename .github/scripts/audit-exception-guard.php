<?php

/*
 * Guards the temporary Composer audit exception for two malformed Packagist advisories
 * (composer/packagist#2042, approved by the owner on 2026-12-10). Fails when:
 *  - laravel/framework is installed below 13.46.0 (the exception must never cover an affected version),
 *  - the exception is still present after 2027-01-31 (forced re-evaluation),
 *  - any other advisory ID is ignored.
 */

const ALLOWED = ['PKSA-8qx3-n5y5-vvnd', 'PKSA-4hy6-m98j-dz9f'];
const MIN_LARAVEL = '13.46.0';
const EXPIRES = '2027-01-31';

$root = dirname(__DIR__, 2);
$composer = json_decode((string) file_get_contents($root.'/composer.json'), true, flags: JSON_THROW_ON_ERROR);
$ignored = array_keys($composer['config']['audit']['ignore'] ?? []);
$fail = [];

if (array_diff($ignored, ALLOWED) !== []) {
    $fail[] = 'Only '.implode(', ', ALLOWED).' may be ignored; found '.implode(', ', $ignored).'.';
}
if ($ignored !== []) {
    if (gmdate('Y-m-d') > EXPIRES) {
        $fail[] = 'The audit exception expired on '.EXPIRES.'; check composer/packagist#2042 and remove it or get a new owner approval.';
    }
    $lock = json_decode((string) file_get_contents($root.'/composer.lock'), true, flags: JSON_THROW_ON_ERROR);
    $laravel = null;
    foreach ($lock['packages'] as $package) {
        if ($package['name'] === 'laravel/framework') {
            $laravel = ltrim($package['version'], 'v');
        }
    }
    if ($laravel === null || version_compare($laravel, MIN_LARAVEL, '<')) {
        $fail[] = 'laravel/framework '.($laravel ?? 'missing').' is below '.MIN_LARAVEL.'; the audit exception only covers fixed versions.';
    }
}

foreach ($fail as $message) {
    fwrite(STDERR, "audit-exception-guard: {$message}\n");
}
echo $fail === [] ? "audit-exception-guard: ok\n" : '';
exit($fail === [] ? 0 : 1);
