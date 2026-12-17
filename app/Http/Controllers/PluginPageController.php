<?php

namespace App\Http\Controllers;

use App\Models\Plugin;
use App\Models\User;
use App\Plugins\Plugins;
use App\Plugins\Sdk\Extensions;
use App\Support\AdminRole;
use App\Support\StudioLayout;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class PluginPageController
{
    public function admin(Request $request, string $vendor, string $name, string $page): Response
    {
        return $this->render($request, 'admin', $vendor.'/'.$name, $page);
    }

    public function member(Request $request, string $vendor, string $name, string $page): Response
    {
        return $this->render($request, 'member', $vendor.'/'.$name, $page);
    }

    public function adminAction(Request $request, string $vendor, string $name, string $page, string $action): RedirectResponse
    {
        return $this->action($request, 'admin', $vendor.'/'.$name, $page, $action);
    }

    public function memberAction(Request $request, string $vendor, string $name, string $page, string $action): RedirectResponse
    {
        return $this->action($request, 'member', $vendor.'/'.$name, $page, $action);
    }

    /** @return array{User, array{plugin: string, title: string, permission: ?string, content: Closure}} */
    private function authorizedPage(Request $request, string $area, string $id, string $key): array
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->disabled_at === null, 403);
        abort_if(Plugins::safeMode(), 404);
        abort_unless(Plugin::query()->whereKey($id)->where('state', Plugin::ENABLED)->where('type', 'extension')->exists(), 404);

        $page = app(Extensions::class)->pageFor($area, $id, $key);
        abort_if($page === null, 404);
        if ($area === 'admin') {
            abort_unless($page['permission'] !== null && AdminRole::can($user, $page['permission']), 403);
        }

        return [$user, $page];
    }

    private function action(Request $request, string $area, string $id, string $key, string $actionKey): RedirectResponse
    {
        [$user] = $this->authorizedPage($request, $area, $id, $key);
        $action = app(Extensions::class)->pageActionsFor($area, $id, $key)[$actionKey] ?? null;
        abort_if($action === null, 404);
        if ($area === 'admin') {
            abort_unless($action['permission'] !== null && AdminRole::can($user, $action['permission']), 403);
        }
        $rules = [];
        foreach ($action['fields'] as $field) {
            $rules[$field['name']] = [$field['required'] ? 'required' : 'nullable', 'string', 'max:2000'];
        }
        $data = $request->validate($rules);
        ($action['handler'])($user, $data);

        return redirect(($area === 'admin' ? '/admin' : '').'/plugin-pages/'.$id.'/'.$key, 303);
    }

    private function render(Request $request, string $area, string $id, string $key): Response
    {
        [$user, $page] = $this->authorizedPage($request, $area, $id, $key);
        $actions = [];
        foreach (app(Extensions::class)->pageActionsFor($area, $id, $key) as $action) {
            if ($area === 'admin' && ($action['permission'] === null || ! AdminRole::can($user, $action['permission']))) {
                continue;
            }
            $actions[] = ['label' => $action['label'], 'fields' => $action['fields'],
                'url' => ($area === 'admin' ? '/admin' : '').'/plugin-pages/'.$id.'/'.$key.'/actions/'.$action['key']];
        }

        $data = ($page['content'])($user);
        abort_unless(is_array($data), 500);
        $items = [];
        foreach (array_slice(is_array($data['items'] ?? null) ? $data['items'] : [], 0, 100) as $item) {
            if (is_array($item) && is_string($item['label'] ?? null) && is_scalar($item['value'] ?? null)) {
                $items[] = ['label' => mb_substr($item['label'], 0, 200), 'value' => mb_substr((string) $item['value'], 0, 2000)];
            }
        }

        return Inertia::render('PluginPage', StudioLayout::for($user, $id.':'.$key) + [
            'area' => $area,
            'title' => $page['title'],
            'actions' => $actions,
            'content' => ['text' => is_string($data['text'] ?? null) ? mb_substr($data['text'], 0, 10000) : '', 'items' => $items],
        ]);
    }
}
