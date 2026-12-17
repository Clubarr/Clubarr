<?php

namespace App\Plugins;

final class RasterAsset
{
    public const MAX_BYTES = 2_000_000;

    public static function mime(string $name, string $bytes, string $digest): ?string
    {
        if (! Manifest::assetName($name) || strlen($bytes) > self::MAX_BYTES || ! hash_equals($digest, hash('sha256', $bytes))) {
            return null;
        }
        $info = @getimagesizefromstring($bytes);
        $expected = match (pathinfo($name, PATHINFO_EXTENSION)) {
            'png' => IMAGETYPE_PNG,
            'jpg', 'jpeg' => IMAGETYPE_JPEG,
            'webp' => IMAGETYPE_WEBP,
            default => null,
        };
        if ($info === false || $expected === null || $info[2] !== $expected || $info[0] < 1 || $info[1] < 1 || $info[0] > 4096 || $info[1] > 4096) {
            return null;
        }

        return image_type_to_mime_type($expected);
    }
}
