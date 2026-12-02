<?php

use App\Services\SiteSettings;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Foyer is the theme new sites start on. A site that already has people and
 * never chose a theme was on Streaming (the old default): keep it there, so an
 * update does not change its look. The admin can pick Foyer under Site → Look.
 */
return new class extends Migration
{
    public function up(): void
    {
        $chosen = DB::table('settings')->where('key', 'theme')->whereNotNull('value')->where('value', '!=', '')->exists();
        if (! $chosen && DB::table('users')->exists()) {
            app(SiteSettings::class)->set(['theme' => 'streaming']);
        }
    }

    public function down(): void
    {
        // Nothing to undo: the theme stays what it was.
    }
};
