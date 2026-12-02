<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A picture the admin uploaded for the site (backgrounds, front page, app
 * icon). Kept in the database, served by Clubarr at /site-images/{key}.
 *
 * @property int $id
 * @property string $name
 * @property string $key
 * @property string $type
 * @property int $width
 * @property int $height
 * @property string $body base64
 * @property Carbon|null $created_at
 */
class SiteImage extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['body'];

    public function url(): string
    {
        return route('site-image', ['key' => $this->key]);
    }

    /** @return array<string, string> key => name, for choosing one */
    public static function options(): array
    {
        return self::query()->orderBy('name')->pluck('name', 'key')->all();
    }

    public static function urlFor(?string $key): ?string
    {
        return filled($key) && self::where('key', $key)->exists() ? route('site-image', ['key' => $key]) : null;
    }
}
