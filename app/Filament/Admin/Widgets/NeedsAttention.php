<?php

namespace App\Filament\Admin\Widgets;

use App\Filament\Admin\Pages\Checks;
use App\Services\Checks as ChecksService;
use App\Support\AdminRole;
use Filament\Support\Components\Attributes\Unexposed;
use Filament\Widgets\Widget;

/**
 * The top of the dashboard: what is broken or waiting for an admin, worst
 * first, each with where to deal with it (from Checks). Advice on the set-up
 * (mail off, no https, an update) stays on the Checks page and its badge.
 */
class NeedsAttention extends Widget
{
    protected string $view = 'filament.admin.needs-attention';

    protected static ?int $sort = -5;

    protected int|string|array $columnSpan = 'full';

    /** @return array{rows: list<array{level: string, title: string, detail: string, url: ?string}>, advice: int, checks: string} */
    #[Unexposed]
    public function attention(): array
    {
        $all = collect(app(ChecksService::class)->all());

        return [
            'rows' => $all->whereIn('level', ['bad', 'todo'])->values()->all(),
            'advice' => $all->where('level', 'warn')->count(),
            'checks' => Checks::getUrl(),
        ];
    }

    public static function canView(): bool
    {
        return AdminRole::full();
    }
}
