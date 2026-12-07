<?php

namespace App\Plugins;

use App\Services\SiteSettings;

/**
 * Publisher signatures: an ed25519 signature (base64) over a package's
 * SHA-256 checksum, by a key Clubarr trusts (config plugins.trusted_keys or
 * keys an admin added). Only then is a plugin "verified".
 */
final class Trust
{
    /** @return list<string> base64 public keys */
    public static function keys(): array
    {
        $added = array_filter(array_map('trim', explode("\n", (string) app(SiteSettings::class)->get('plugin_trusted_keys'))));

        return array_values(array_unique([...config('plugins.trusted_keys'), ...$added]));
    }

    public static function verify(string $checksum, ?string $signature): bool
    {
        if ($signature === null || $signature === '' || ! preg_match('/^[a-f0-9]{64}$/D', $checksum)) {
            return false;
        }
        $sig = base64_decode($signature, true);
        if ($sig === false || strlen($sig) !== SODIUM_CRYPTO_SIGN_BYTES) {
            return false;
        }
        foreach (self::keys() as $key) {
            $public = base64_decode($key, true);
            if ($public !== false && strlen($public) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES && sodium_crypto_sign_verify_detached($sig, $checksum, $public)) {
                return true;
            }
        }

        return false;
    }

    public static function validKey(string $key): bool
    {
        $public = base64_decode(trim($key), true);

        return $public !== false && strlen($public) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES;
    }
}
