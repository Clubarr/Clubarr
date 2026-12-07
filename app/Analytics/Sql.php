<?php

namespace App\Analytics;

use Illuminate\Support\Facades\DB;

/** Date parts in SQL for SQLite, PostgreSQL and MariaDB (times are stored in UTC). */
final class Sql
{
    public static function hour(string $column): string
    {
        return match (DB::getDriverName()) {
            'pgsql' => "EXTRACT(HOUR FROM {$column})::int",
            'sqlite' => "CAST(strftime('%H', {$column}) AS INTEGER)",
            default => "HOUR({$column})",
        };
    }

    /** 0 = Sunday. */
    public static function weekday(string $column): string
    {
        return match (DB::getDriverName()) {
            'pgsql' => "EXTRACT(DOW FROM {$column})::int",
            'sqlite' => "CAST(strftime('%w', {$column}) AS INTEGER)",
            default => "(DAYOFWEEK({$column}) - 1)",
        };
    }

    public static function day(string $column): string
    {
        return match (DB::getDriverName()) {
            'pgsql' => "TO_CHAR({$column}, 'YYYY-MM-DD')",
            'sqlite' => "strftime('%Y-%m-%d', {$column})",
            default => "DATE_FORMAT({$column}, '%Y-%m-%d')",
        };
    }

    public static function hourBucket(string $column): string
    {
        return match (DB::getDriverName()) {
            'pgsql' => "TO_CHAR({$column}, 'YYYY-MM-DD HH24:00')",
            'sqlite' => "strftime('%Y-%m-%d %H:00', {$column})",
            default => "DATE_FORMAT({$column}, '%Y-%m-%d %H:00')",
        };
    }
}
