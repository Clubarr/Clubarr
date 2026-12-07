<?php

namespace App\Plugins;

use App\Models\Plugin;
use App\Models\User;
use App\Plugins\Sdk\Extensions;
use App\Services\SiteSettings;
use App\Support\AdminRole;
use Throwable;

/**
 * Plugin widgets on the admin dashboard, in the order and with the ones
 * hidden the admin chose (Plugins → Widgets). A widget whose data fails
 * shows an error and is recorded on its plugin; the dashboard goes on.
 */
final class Widgets
{
    public function __construct(private Extensions $extensions) {}

    /** @return array{order: list<string>, hidden: list<string>} */
    public static function layout(): array
    {
        $saved = json_decode((string) app(SiteSettings::class)->get('dashboard_widgets'), true);

        return ['order' => array_values(array_filter((array) ($saved['order'] ?? []), 'is_string')), 'hidden' => array_values(array_filter((array) ($saved['hidden'] ?? []), 'is_string'))];
    }

    /** @return list<array{key: string, label: string, plugin: string}> every registered widget, in the chosen order */
    public function available(): array
    {
        $order = array_flip(self::layout()['order']);
        $all = [];
        foreach ($this->extensions->widgets() as $key => $widget) {
            $all[] = ['key' => $key, 'label' => $widget['label'], 'plugin' => $widget['plugin']];
        }
        usort($all, fn ($a, $b) => ($order[$a['key']] ?? PHP_INT_MAX) <=> ($order[$b['key']] ?? PHP_INT_MAX) ?: strcmp($a['key'], $b['key']));

        return $all;
    }

    /** @return list<array<string, mixed>> the visible widgets this admin may see, with their data */
    public function forAdmin(User $admin): array
    {
        $hidden = self::layout()['hidden'];
        $widgets = $this->extensions->widgets();
        $shown = [];
        foreach ($this->available() as $item) {
            $widget = $widgets[$item['key']];
            if (in_array($item['key'], $hidden, true) || ! AdminRole::can($admin, $widget['permission'])) {
                continue;
            }
            try {
                $data = ($widget['data'])();
                $shown[] = $item + ['data' => is_array($data) ? array_intersect_key($data, array_flip(['value', 'detail', 'items', 'text', 'url'])) : ['text' => (string) $data], 'error' => null];
            } catch (Throwable $e) {
                $plugin = Plugin::query()->find($item['plugin']);
                if ($plugin !== null) {
                    PluginManager::fail($plugin, $e, 'widget '.$item['key']);
                }
                $shown[] = $item + ['data' => null, 'error' => __('This widget could not load. See the plugin\'s errors.')];
            }
        }

        return $shown;
    }
}
