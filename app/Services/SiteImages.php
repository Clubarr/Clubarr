<?php

namespace App\Services;

use App\Models\SiteImage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Pictures for the site. Only PNG, JPEG or WebP (no SVG, which can carry
 * scripts), at most 2 MB. With GD they are drawn again, which drops
 * everything but the picture (camera data, GPS, anything hidden).
 */
class SiteImages
{
    public const MAX_BYTES = 2 * 1024 * 1024;

    private const TYPES = ['image/png', 'image/jpeg', 'image/webp'];

    public function store(string $bytes, string $name, int $maxSide = 3000): SiteImage
    {
        [$type, $width, $height] = $this->check($bytes);
        [$bytes, $type, $width, $height] = $this->redraw($bytes, $type, $width, $height, $maxSide, false);

        return SiteImage::create(['name' => mb_substr(trim($name) ?: __('Picture'), 0, 100), 'key' => Str::random(24), 'type' => $type,
            'width' => $width, 'height' => $height, 'body' => base64_encode($bytes)]);
    }

    /** The app icon: square, 512 × 512 PNG (cut to the middle when not square). */
    public function storeIcon(string $bytes): SiteImage
    {
        [$type, $width, $height] = $this->check($bytes);
        if ($width < 192 || $height < 192) {
            throw new RuntimeException(__('The icon must be at least 192 × 192 pixels.'));
        }
        [$bytes, $type, $width, $height] = $this->redraw($bytes, $type, $width, $height, 512, true);

        return SiteImage::create(['name' => __('App icon'), 'key' => Str::random(24), 'type' => $type, 'width' => $width, 'height' => $height, 'body' => base64_encode($bytes)]);
    }

    /** @return array{type: string, body: string}|null */
    public static function get(string $key): ?array
    {
        $image = SiteImage::where('key', $key)->first(['type', 'body']);

        return $image === null ? null : ['type' => $image->type, 'body' => (string) base64_decode($image->body)];
    }

    /** @return array{0: string, 1: int, 2: int} */
    private function check(string $bytes): array
    {
        if ($bytes === '' || strlen($bytes) > self::MAX_BYTES) {
            throw new RuntimeException(__('A picture must be at most :mb MB.', ['mb' => self::MAX_BYTES / 1024 / 1024]));
        }
        $info = @getimagesizefromstring($bytes);
        if (! is_array($info) || ! in_array($info['mime'], self::TYPES, true) || $info[0] < 16 || $info[1] < 16 || $info[0] > 8000 || $info[1] > 8000) {
            throw new RuntimeException(__('The picture must be a PNG, JPEG or WebP.'));
        }

        return [$info['mime'], $info[0], $info[1]];
    }

    /** @return array{0: string, 1: string, 2: int, 3: int} */
    private function redraw(string $bytes, string $type, int $width, int $height, int $maxSide, bool $square): array
    {
        if (! extension_loaded('gd')) {
            if ($square) {
                throw new RuntimeException(__('This Clubarr can\'t make icons (PHP without GD).'));
            }

            return [$bytes, $type, $width, $height];
        }
        $source = @imagecreatefromstring($bytes);
        if ($source === false) {
            throw new RuntimeException(__('The picture must be a PNG, JPEG or WebP.'));
        }
        $sx = $sy = 0;
        $sw = $width;
        $sh = $height;
        if ($square) {
            $side = min($width, $height);
            $sx = intdiv($width - $side, 2);
            $sy = intdiv($height - $side, 2);
            $sw = $sh = $side;
        }
        $scale = min(1, $maxSide / max($sw, $sh));
        $w = max(1, (int) round($sw * $scale));
        $h = max(1, (int) round($sh * $scale));
        $canvas = imagecreatetruecolor($w, $h);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagefill($canvas, 0, 0, (int) imagecolorallocatealpha($canvas, 0, 0, 0, 127));
        imagecopyresampled($canvas, $source, 0, 0, $sx, $sy, $w, $h, $sw, $sh);
        ob_start();
        $out = match (true) {
            $square || $type === 'image/png' => imagepng($canvas, null, 6),
            $type === 'image/webp' && function_exists('imagewebp') => imagewebp($canvas, null, 85),
            default => imagejpeg($canvas, null, 85),
        };
        $data = (string) ob_get_clean();
        imagedestroy($canvas);
        imagedestroy($source);
        if (! $out || $data === '') {
            throw new RuntimeException(__('The picture could not be read.'));
        }
        $newType = $square || $type === 'image/png' ? 'image/png' : ($type === 'image/webp' && function_exists('imagewebp') ? 'image/webp' : 'image/jpeg');

        return [$data, $newType, $w, $h];
    }
}
