<?php

namespace App\Http\Controllers;

use App\Models\Plugin;
use App\Plugins\Manifest;
use App\Plugins\Plugins;
use App\Plugins\RasterAsset;
use Illuminate\Http\Response;

final class PluginAssetController
{
    public function __invoke(string $vendor, string $name, string $asset): Response
    {
        abort_if(Plugins::safeMode() || ! Manifest::assetName($asset), 404);
        $plugin = Plugin::query()->whereKey($vendor.'/'.$name)->where('state', Plugin::ENABLED)->where('type', 'extension')->where('verified', true)->first();
        abort_if($plugin === null, 404);
        $manifest = $plugin->manifest();
        abort_unless(in_array('assets', $manifest->permissions(), true), 404);
        $digest = $manifest->assets()[$asset] ?? null;
        abort_if($digest === null, 404);
        $folder = Plugins::dir($plugin->id).'/assets';
        $path = $folder.'/'.$asset;
        $root = realpath(Plugins::path());
        $real = realpath($path);
        abort_unless($root !== false && $real !== false && $real === $root.'/'.$plugin->id.'/assets/'.$asset && ! is_link($path) && is_file($real), 404);
        $size = filesize($real);
        abort_if($size === false || $size > RasterAsset::MAX_BYTES, 404);
        $bytes = file_get_contents($real, false, null, 0, RasterAsset::MAX_BYTES + 1);
        abort_if($bytes === false, 404);
        $mime = RasterAsset::mime($asset, $bytes, $digest);
        abort_if($mime === null, 404);

        return response($bytes, 200, [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cross-Origin-Resource-Policy' => 'same-origin',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
