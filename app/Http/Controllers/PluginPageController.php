<?php

namespace App\Http\Controllers;

use App\Models\Plugin;
use App\Models\User;
use App\Plugins\Plugins;
use App\Plugins\Sdk\Extensions;
use App\Support\AdminRole;
use App\Support\StudioLayout;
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

    private function render(Request $request, string $area, string $id, string $key): Response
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
            'content' => ['text' => is_string($data['text'] ?? null) ? mb_substr($data['text'], 0, 10000) : '', 'items' => $items],
        ]);
    }
}
