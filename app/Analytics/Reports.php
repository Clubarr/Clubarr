<?php

namespace App\Analytics;

use App\Models\Alert;
use App\Models\MediaServer;
use App\Models\Plugin;
use App\Models\ServerCheck;
use App\Models\User;
use App\Plugins\PluginManager;
use App\Plugins\Sdk\Extensions;
use App\Services\Health\IntegrationHealth;
use App\Services\SiteSettings;
use App\Support\AdminRole;
use App\Support\Permission;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * A report for a period, compared with the period before: streaming,
 * members, requests, servers, integrations, automation and alerts. As an
 * array (JSON), as CSV rows, or mailed on a schedule to the staff who asked
 * for it and may see statistics.
 */
final class Reports
{
    public const SCHEDULES = ['off', 'daily', 'weekly', 'monthly'];

    public function __construct(private MediaAnalytics $media, private MemberAnalytics $members, private RequestAnalytics $requests, private AutomationAnalytics $automation) {}

    /**
     * Only sections the viewer may see on their own pages: servers,
     * integrations and alerts need system.view; automation needs
     * automation.manage.
     *
     * @return array<string, mixed>
     */
    public function build(Period $period, User $viewer): array
    {
        $system = AdminRole::can($viewer, Permission::SYSTEM);
        $automationAllowed = AdminRole::can($viewer, Permission::AUTOMATION);
        $previous = $period->previous();
        $media = $this->media->summary($period);
        $members = $this->members->summary($period)['totals'];
        $before = $this->members->summary($previous)['totals'];
        $requests = $this->requests->summary($period)['totals'];
        $requestsBefore = $this->requests->summary($previous)['totals'];

        return [
            'site' => (string) app(SiteSettings::class)->get('site_name'),
            'period' => $period->toArray(),
            'generatedAt' => now()->toIso8601String(),
            'sections' => array_filter([
                'streaming' => ['current' => $media['totals'], 'previous' => $media['previous'], 'titles' => array_slice($media['titles'], 0, 5)],
                'members' => ['current' => $members, 'previous' => $before],
                'requests' => ['current' => $requests, 'previous' => $requestsBefore],
                'servers' => ! $system ? null : ['current' => MediaServer::query()->orderBy('name')->get()->map(fn (MediaServer $s) => ['name' => $s->name, 'type' => $s->type->value,
                    'uptime' => ServerCheck::uptime($s, $period->days()),
                    'failedChecks' => ServerCheck::query()->where('media_server_id', $s->id)->where('up', false)->whereBetween('checked_at', [$period->from, $period->to])->count()])->all()],
                'integrations' => ! $system ? null : ['current' => array_map(fn (array $i) => ['name' => $i['name'], 'status' => $i['status'], 'lastError' => $i['last_error']], IntegrationHealth::all())],
                'automation' => ! $automationAllowed ? null : ['current' => $this->automation->summary($period)['totals'], 'previous' => $this->automation->summary($previous)['totals']],
                'plugins' => $this->pluginSections($period) ?: null,
                'alerts' => ! $system ? null : ['current' => Alert::query()->whereBetween('opened_at', [$period->from, $period->to])->selectRaw('severity, count(*) as n')->groupBy('severity')->pluck('n', 'severity')
                    ->map(fn ($n) => (int) $n)->all()],
            ]),
        ];
    }

    /** @return array{current: array<string, int|float|string|null>}|array{} sections plugins add (SDK reportSection), as "label · metric" */
    private function pluginSections(Period $period): array
    {
        $current = [];
        foreach (app(Extensions::class)->reportSections() as $key => $section) {
            try {
                foreach ((array) ($section['data'])($period) as $metric => $value) {
                    $current[$section['label'].' · '.$metric] = is_scalar($value) || $value === null ? $value : json_encode($value);
                }
            } catch (\Throwable $e) {
                if (($plugin = Plugin::query()->find($section['plugin'])) !== null) {
                    PluginManager::fail($plugin, $e, 'report '.$key);
                }
            }
        }

        return $current === [] ? [] : ['current' => $current];
    }

    /** @return list<list<string>> section, metric, value, previous */
    public function csv(array $report): array
    {
        $rows = [['section', 'metric', 'value', 'previous']];
        foreach ($report['sections'] as $section => $data) {
            $current = $data['current'];
            if (array_is_list($current)) {
                foreach ($current as $i => $item) {
                    foreach ($item as $metric => $value) {
                        $rows[] = [$section, $this->cell(($item['name'] ?? $i).' · '.$metric), $this->cell($value), ''];
                    }
                }

                continue;
            }
            foreach ($current as $metric => $value) {
                $rows[] = [$section, (string) $metric, $this->cell($value), $this->cell($data['previous'][$metric] ?? null)];
            }
        }

        return $rows;
    }

    private function cell(mixed $value): string
    {
        $text = $value === null ? '' : (is_bool($value) ? ($value ? 'yes' : 'no') : (is_array($value) ? json_encode($value) : (string) $value));

        // A spreadsheet must not run a cell as a formula.
        return preg_match('/^[=+\-@\t\r]/', $text) ? "'".$text : $text;
    }

    /** Whether today is a day the schedule sends, and the period it covers. */
    public static function due(string $schedule, Carbon $now): ?Period
    {
        return match ($schedule) {
            'daily' => Period::of('24h'),
            'weekly' => $now->isMonday() ? Period::of('7d') : null,
            'monthly' => $now->day === 1 ? Period::of('30d') : null,
            default => null,
        };
    }

    /** @return Collection<int, User> staff who asked for the report and may still see statistics */
    public static function recipients(): Collection
    {
        $ids = array_filter(array_map('intval', explode(',', (string) app(SiteSettings::class)->get('report_recipients'))));

        return User::query()->whereIn('id', $ids)->where('is_admin', true)->get()->filter(fn (User $u) => AdminRole::can($u, Permission::STATISTICS))->values();
    }
}
