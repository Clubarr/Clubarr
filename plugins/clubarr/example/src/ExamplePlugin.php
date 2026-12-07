<?php

namespace Clubarr\Example;

use App\Analytics\Period;
use App\Models\PlaySession;
use App\Plugins\Sdk\Extensions;
use App\Plugins\Sdk\Plugin;
use App\Support\Permission;
use Illuminate\Support\Facades\Cache;

/** One of each extension point, on real data. */
final class ExamplePlugin extends Plugin
{
    public function register(Extensions $extensions): void
    {
        // A workflow step (Automation): writes a note to the audit log.
        $extensions->workflowNode(new NoteAction);

        // A hook: counts members whose access ended, from audit entries.
        $extensions->on('member.access_ended', fn () => Cache::increment('plugin:clubarr/example:ended'));

        // A dashboard widget, for staff who may see statistics.
        $extensions->widget('ended', 'Access ended (since the example plugin was on)', fn () => [
            'value' => (int) Cache::get('plugin:clubarr/example:ended', 0),
            'detail' => (string) $this->context->config('greeting', 'Counted by the example plugin.'),
        ], Permission::STATISTICS);

        // A navigation link in the admin.
        $extensions->navigation('admin', 'docs', 'Plugin guide', 'https://github.com/Lolles1911/Clubarr-next/blob/main/docs/plugins/README.md', Permission::PLUGINS);

        // An analytics card and a report section: plays per source in the period.
        $plays = fn (Period $period) => PlaySession::query()->whereBetween('started_at', [$period->from, $period->to])
            ->selectRaw('source, count(*) as plays')->groupBy('source')->pluck('plays', 'source')->map(fn ($n) => (int) $n)->all();
        $extensions->analyticsCard('sources', 'Plays by source (example)', fn (Period $period) => ['items' => collect($plays($period))->map(fn ($n, $s) => [$s, $n])->values()->all()]);
        $extensions->reportSection('sources', 'Plays by source (example plugin)', $plays);
    }
}
