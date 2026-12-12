<?php

use App\Plugins\Manifest;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            $id = 'clubarr/commerce';
            $mode = DB::table('settings')->where('key', 'commerce_enabled')->value('value');
            $managed = DB::table('settings')->where('key', 'internal_commerce_plugin_setup')->value('value') === '1';
            $plugin = DB::table('plugins')->where('id', $id)->first();
            if ($plugin === null && ($managed || ! in_array($mode, ['0', '1'], true))) {
                return; // Fresh installation or a previously removed extension.
            }
            if ($plugin !== null && ($plugin->source !== 'bundled' || ! $plugin->verified)) {
                return;
            }

            $manifest = Manifest::fromFile(base_path('plugins/clubarr/commerce/plugin.json'));
            $metadata = ['version' => $manifest->version(), 'manifest' => json_encode($manifest->data, JSON_THROW_ON_ERROR), 'updated_at' => now()];
            if ($plugin === null) {
                // Register the image's provider. Do not copy financial data or open the storefront.
                DB::table('plugins')->insert($metadata + [
                    'id' => $id, 'name' => $manifest->data['name'], 'type' => 'extension',
                    'source' => 'bundled', 'verified' => true, 'state' => 'enabled', 'created_at' => now(),
                ]);
            } elseif ($plugin->version === '0.1.0') {
                DB::table('plugins')->where('id', $id)->update($metadata + ['checksum' => null]);
            }
            if ($plugin !== null && $plugin->state !== 'enabled' && $mode === '1') {
                return; // Leave an active legacy store reachable without silently enabling a stopped plugin.
            }
            DB::table('settings')->updateOrInsert(['key' => 'internal_commerce_plugin_setup'], ['value' => '1', 'updated_at' => now()]);
        });
    }

    public function down(): void
    {
        // Keep the installed state, explicit removals, and all financial records across rollback.
    }
};
