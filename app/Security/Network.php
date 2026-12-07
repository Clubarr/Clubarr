<?php

namespace App\Security;

/** Small IP helpers: CIDR checks and the network a "household" shares (/24 for IPv4, /48 for IPv6). */
final class Network
{
    public static function validCidr(string $cidr): bool
    {
        [$ip, $bits] = array_pad(explode('/', trim($cidr), 2), 2, null);
        $bin = @inet_pton((string) $ip);

        return $bin !== false && ($bits === null || (ctype_digit($bits) && (int) $bits <= strlen($bin) * 8));
    }

    public static function inCidr(string $ip, string $cidr): bool
    {
        [$net, $bits] = array_pad(explode('/', trim($cidr), 2), 2, null);
        $a = @inet_pton($ip);
        $b = @inet_pton((string) $net);
        if ($a === false || $b === false || strlen($a) !== strlen($b)) {
            return false;
        }
        $bits = $bits === null ? strlen($a) * 8 : (int) $bits;
        $bytes = intdiv($bits, 8);
        if (substr($a, 0, $bytes) !== substr($b, 0, $bytes)) {
            return false;
        }
        $rest = $bits % 8;

        return $rest === 0 || ((ord($a[$bytes]) ^ ord($b[$bytes])) & (0xFF << (8 - $rest)) & 0xFF) === 0;
    }

    /** @param  list<string>  $cidrs */
    public static function inAny(string $ip, array $cidrs): bool
    {
        foreach ($cidrs as $cidr) {
            if (self::inCidr($ip, $cidr)) {
                return true;
            }
        }

        return false;
    }

    /** The /24 (IPv4) or /48 (IPv6) an address is in: one home, one office, one carrier pool. */
    public static function household(string $ip): ?string
    {
        $bin = @inet_pton($ip);
        if ($bin === false) {
            return null;
        }

        return strlen($bin) === 4 ? implode('.', array_slice(explode('.', $ip), 0, 3)).'.0/24' : bin2hex(substr($bin, 0, 6)).'::/48';
    }

    /** For people without security.manage: 81.2.69.x, 2a00:1450:4001:x. */
    public static function mask(?string $ip): ?string
    {
        if ($ip === null) {
            return null;
        }
        $bin = @inet_pton($ip);
        if ($bin === false) {
            return null;
        }
        if (strlen($bin) === 4) {
            return implode('.', array_slice(explode('.', $ip), 0, 3)).'.x';
        }
        $groups = str_split(bin2hex(substr($bin, 0, 6)), 4);

        return implode(':', array_map(fn ($g) => ltrim($g, '0') ?: '0', $groups)).':x';
    }
}
