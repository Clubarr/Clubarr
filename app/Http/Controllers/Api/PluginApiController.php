<?php

namespace App\Http\Controllers\Api;

use App\Models\ApiKey;
use App\Models\Plugin;
use App\Plugins\PluginManager;
use App\Plugins\Sdk\Extensions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * /api/v1/plugins/<vendor>/<name>/<path>: one fixed route (cached routes
 * stay valid) that hands the request to the plugin's handler, for keys with
 * the scope the plugin asked for.
 */
final class PluginApiController
{
    public function __invoke(Request $request, Extensions $extensions, string $vendor, string $name, string $path = ''): Response
    {
        $id = $vendor.'/'.$name;
        $route = collect($extensions->apiRoutes())->first(fn (array $r) => $r['plugin'] === $id && $r['method'] === $request->method() && $r['path'] === trim($path, '/'));
        if ($route === null) {
            return new JsonResponse(['message' => 'Not found.'], 404);
        }
        /** @var ApiKey $key */
        $key = $request->attributes->get('api_key');
        if (! $key->allows($route['scope'])) {
            return new JsonResponse(['message' => 'This key lacks the scope '.$route['scope'].'.'], 403);
        }
        try {
            $answer = ($route['action'])($request);

            return $answer instanceof Response ? $answer : new JsonResponse($answer);
        } catch (Throwable $e) {
            $plugin = Plugin::query()->find($id);
            if ($plugin !== null) {
                PluginManager::fail($plugin, $e, 'api '.$route['path']);
            }

            return new JsonResponse(['message' => 'The plugin could not answer.'], 500);
        }
    }
}
