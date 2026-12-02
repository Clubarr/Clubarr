<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * A page of the admin's own, at /p/{slug} ("About us", "Rules", "FAQ").
 * The text is Markdown: HTML is shown as text and unsafe links are removed.
 *
 * @property int $id
 * @property string $title
 * @property string $slug
 * @property string $body
 * @property bool $published
 * @property bool $in_menu
 * @property int $sort
 */
class SitePage extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['published' => 'boolean', 'in_menu' => 'boolean', 'sort' => 'integer'];
    }

    public function html(): HtmlString
    {
        return self::markdown($this->body);
    }

    public static function markdown(string $text): HtmlString
    {
        return new HtmlString(Str::markdown($text, ['html_input' => 'escape', 'allow_unsafe_links' => false, 'max_nesting_level' => 20]));
    }

    /** @return Collection<int, self> published pages for the menu */
    public static function menu(): Collection
    {
        return self::where('published', true)->where('in_menu', true)->orderBy('sort')->orderBy('title')->get(['id', 'title', 'slug']);
    }
}
