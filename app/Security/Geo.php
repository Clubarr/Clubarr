<?php

namespace App\Security;

use App\Plugins\Marketplace;
use App\Services\SiteSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Optional, local IP-to-country lookup (Settings → Security → Geolocation).
 * Off by default; the data is a free CSV the admin imports (DB-IP Lite
 * country or IP2Location LITE DB1) with clubarr:geo-import. Member IPs are
 * never sent anywhere. Country only: IP geolocation is imprecise (VPNs,
 * mobile carriers, satellite links), and the detection treats it so.
 */
final class Geo
{
    /** Approximate country centres (lat, lon) for distance estimates; countries not listed are never used for impossible travel. */
    private const CENTRES = 'AD:42.5,1.5;AE:24,54;AF:33,65;AL:41,20;AM:40,45;AO:-12.5,18.5;AR:-34,-64;AT:47.3,13.3;AU:-27,133;AZ:40.5,47.5;BA:44,18;BD:24,90;BE:50.8,4;BG:43,25;'
        .'BH:26,50.5;BO:-17,-65;BR:-10,-55;BY:53,28;CA:60,-95;CH:47,8;CL:-30,-71;CN:35,105;CO:4,-72;CR:10,-84;CU:21.5,-80;CY:35,33;CZ:49.75,15.5;DE:51,9;DK:56,10;DO:19,-70.7;'
        .'DZ:28,3;EC:-2,-77.5;EE:59,26;EG:27,30;ES:40,-4;ET:8,38;FI:64,26;FR:46,2;GB:54,-2;GE:42,43.5;GH:8,-2;GR:39,22;GT:15.5,-90.25;HK:22.25,114.2;HR:45.2,15.5;HU:47,20;'
        .'ID:-5,120;IE:53,-8;IL:31.5,34.75;IN:20,77;IQ:33,44;IR:32,53;IS:65,-18;IT:42.8,12.8;JM:18.25,-77.5;JO:31,36;JP:36,138;KE:1,38;KR:37,127.5;KW:29.3,47.7;KZ:48,68;'
        .'LB:33.8,35.8;LI:47.2,9.5;LK:7,81;LT:56,24;LU:49.75,6.2;LV:57,25;MA:32,-5;MC:43.7,7.4;MD:47,29;ME:42.5,19.3;MK:41.8,22;MT:35.9,14.4;MX:23,-102;MY:2.5,112.5;'
        .'NG:10,8;NL:52.5,5.75;NO:62,10;NP:28,84;NZ:-41,174;OM:21,57;PA:9,-80;PE:-10,-76;PH:13,122;PK:30,70;PL:52,20;PT:39.5,-8;PY:-23,-58;QA:25.5,51.25;RO:46,25;RS:44,21;'
        .'RU:60,100;SA:25,45;SE:62,15;SG:1.37,103.8;SI:46,15;SK:48.7,19.5;TH:15,100;TN:34,9;TR:39,35;TW:23.5,121;UA:49,32;US:38,-97;UY:-33,-56;UZ:41,64;VE:8,-66;VN:16,106;'
        .'ZA:-29,24;ZW:-20,30';

    public static function enabled(): bool
    {
        return app(SiteSettings::class)->get('security_geo') === '1';
    }

    /** ISO country code, or null (geolocation off, a local address, or not in the data). */
    public static function country(?string $ip): ?string
    {
        if ($ip === null || ! self::enabled() || ! Marketplace::publicAddress($ip)) {
            return null;
        }
        $key = self::key($ip);
        if ($key === null) {
            return null;
        }
        static $cache = [];
        if (array_key_exists($key, $cache)) {
            return $cache[$key];
        }
        $row = DB::table('geo_ranges')->where('ip_from', '<=', $key)->orderByDesc('ip_from')->first(['ip_to', 'country']);

        return $cache[$key] = ($row !== null && strcmp($key, (string) $row->ip_to) <= 0) ? strtoupper((string) $row->country) : null;
    }

    /** 32 hex characters; IPv4 as an IPv4-mapped IPv6 address, so both share one ordering. */
    public static function key(string $ip): ?string
    {
        $bin = @inet_pton($ip);
        if ($bin === false) {
            return null;
        }
        if (strlen($bin) === 4) {
            $bin = str_repeat("\0", 10)."\xff\xff".$bin;
        }

        return bin2hex($bin);
    }

    public static function rows(): int
    {
        return Schema::hasTable('geo_ranges') ? DB::table('geo_ranges')->count() : 0;
    }

    /** Kilometres between two country centres, or null when either is unknown. */
    public static function distanceKm(string $a, string $b): ?float
    {
        static $centres = null;
        $centres ??= collect(explode(';', self::CENTRES))->mapWithKeys(function (string $pair) {
            [$code, $at] = explode(':', $pair);

            return [$code => array_map('floatval', explode(',', $at))];
        })->all();
        if (! isset($centres[$a], $centres[$b])) {
            return null;
        }
        [$lat1, $lon1] = array_map('deg2rad', $centres[$a]);
        [$lat2, $lon2] = array_map('deg2rad', $centres[$b]);
        $h = sin(($lat2 - $lat1) / 2) ** 2 + cos($lat1) * cos($lat2) * sin(($lon2 - $lon1) / 2) ** 2;

        return 2 * 6371 * asin(min(1, sqrt($h)));
    }
}
