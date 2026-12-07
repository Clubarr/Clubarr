<?php

namespace App\Console\Commands;

use App\Security\Geo;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Loads a free IP-to-country CSV into geo_ranges, replacing what was there:
 * DB-IP "IP to Country Lite" (start,end,country) or IP2Location LITE DB1
 * ("from","to","CC","Country", numbers). Nothing is downloaded by Clubarr.
 */
class ImportGeoData extends Command
{
    protected $signature = 'clubarr:geo-import {file : Path to the CSV (e.g. /config/geo/dbip-country-lite.csv)}';

    protected $description = 'Import an IP-to-country CSV for optional local geolocation';

    public function handle(): int
    {
        $path = (string) $this->argument('file');
        $handle = is_file($path) ? fopen($path, 'r') : false;
        if ($handle === false) {
            $this->error('Can\'t read '.$path);

            return self::FAILURE;
        }
        $rows = 0;
        $skipped = 0;
        DB::transaction(function () use ($handle, &$rows, &$skipped) {
            DB::table('geo_ranges')->delete();
            $batch = [];
            while (($line = fgetcsv($handle, 512, ',', '"', '')) !== false) {
                [$start, $end, $country] = [$line[0] ?? '', $line[1] ?? '', strtoupper(trim((string) ($line[2] ?? '')))];
                if (ctype_digit($start) && ctype_digit($end)) { // IP2Location: IPv4 as numbers
                    $start = long2ip((int) $start);
                    $end = long2ip((int) $end);
                }
                $from = Geo::key(trim((string) $start));
                $to = Geo::key(trim((string) $end));
                if ($from === null || $to === null || ! preg_match('/^[A-Z]{2}$/D', $country) || $country === 'ZZ') {
                    $skipped++;

                    continue;
                }
                $batch[] = ['ip_from' => $from, 'ip_to' => $to, 'country' => $country];
                if (count($batch) === 500) {
                    DB::table('geo_ranges')->insert($batch);
                    $rows += 500;
                    $batch = [];
                }
            }
            if ($batch !== []) {
                DB::table('geo_ranges')->insert($batch);
                $rows += count($batch);
            }
        });
        fclose($handle);
        $this->info("Imported {$rows} ranges ({$skipped} lines skipped). Turn geolocation on under Settings → Security.");

        return self::SUCCESS;
    }
}
