<?php

namespace App\Http\Controllers;

use App\Enums\ServerType;
use App\Integrations\IntegrationEngine;
use App\MediaServers\Data\RemoteUser;
use App\MediaServers\MediaServerException;
use App\MediaServers\ServerHttp;
use App\Models\MediaServer;
use App\Services\Audit;
use App\Services\ExistingUsers;
use App\Services\PlexFinder;
use App\Services\PlexLogin;
use App\Services\ServerSync;
use App\Services\UserImport;
use App\Support\AdminRole;
use App\Support\Permission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Throwable;

final class AdminServerToolsController
{
    private const PLEX_SIGN_IN = 'studio.plex';

    public function plex(Request $request, PlexLogin $login, PlexFinder $finder): JsonResponse
    {
        abort_unless(AdminRole::can(null, Permission::SERVERS), 403);
        $data = $request->validate([
            'action' => ['required', Rule::in(['start', 'check', 'find'])],
            'server' => ['nullable', 'integer', 'exists:media_servers,id'],
            'api_key' => ['nullable', 'string', 'max:500'],
        ]);
        $server = isset($data['server']) ? MediaServer::findOrFail($data['server']) : null;
        abort_if($server !== null && $server->type !== ServerType::Plex, 422);
        $context = $request->session()->get(self::PLEX_SIGN_IN, []);
        try {
            if ($data['action'] === 'start') {
                $destination = $server !== null ? route('filament.admin.studio.servers.edit', $server) : route('filament.admin.studio.servers.new');
                $pin = $login->start($destination);
                $request->session()->put(self::PLEX_SIGN_IN, ['server' => $server?->id, 'until' => now()->addMinutes(15)->timestamp, 'pin' => $pin]);

                return response()->json(['url' => $pin['url']]);
            }
            $signIn = self::signIn($request, $server);
            if ($data['action'] === 'find') {
                $token = $data['api_key'] ?? $signIn['token'] ?? $server?->api_key;
                if (! filled($token)) {
                    $network = PlexFinder::networkOf($request->getHost()) ?? PlexFinder::networkOf(parse_url((string) config('app.url'), PHP_URL_HOST) ?: null);
                    if ($network === null) {
                        return response()->json(['message' => __('Sign in with Plex or enter the server address manually.')], 422);
                    }

                    return response()->json(['servers' => array_map(fn (array $candidate) => $candidate + [
                        'name' => 'Plex', 'local' => true, 'ok' => true, 'ms' => null,
                    ], $finder->scan($network))]);
                }

                return response()->json(['servers' => $finder->fromAccount($token)]);
            }
            if ($signIn === []) {
                return response()->json(['message' => __('The Plex sign-in expired. Start again.')], 409);
            }
            if (isset($context['token'])) {
                return response()->json(['name' => $context['name']]);
            }
            $pin = $context['pin'];
            $token = $login->token($pin['id'], $pin['code']);
            if ($token === null) {
                return response()->json(['name' => null]);
            }
            $who = $login->identity($token);
            $request->session()->put(self::PLEX_SIGN_IN, ['server' => $server?->id, 'until' => $context['until'], 'token' => $token, 'name' => $who->username]);
            Audit::log('server.plex_signed_in', $server, ['plex_user' => $who->username]);

            return response()->json(['name' => $who->username]);
        } catch (MediaServerException $error) {
            return response()->json(['message' => $error->getMessage()], 503)->header('Cache-Control', 'private, no-store');
        }
    }

    /** @return array{token?: string, name?: string, pin?: array{id: string, code: string, url: string}} */
    public static function signIn(Request $request, ?MediaServer $server): array
    {
        $context = $request->session()->get(self::PLEX_SIGN_IN);
        if (! is_array($context) || ($context['server'] ?? null) !== $server?->id || ($context['until'] ?? 0) <= now()->timestamp) {
            return [];
        }

        return $context;
    }

    public static function clearSignIn(Request $request): void
    {
        $request->session()->forget(self::PLEX_SIGN_IN);
    }

    public function testConnection(Request $request, ?MediaServer $server = null): JsonResponse
    {
        abort_unless(AdminRole::can(null, Permission::SERVERS), 403);
        $data = $request->validate([
            'type' => [$server === null ? 'required' : 'nullable', Rule::enum(ServerType::class)],
            'url' => ['required', 'url:http,https', 'max:255'], 'api_key' => ['nullable', 'string', 'max:500'],
        ]);
        $type = $server->type ?? ServerType::from($data['type']);
        $token = $type === ServerType::Plex ? (self::signIn($request, $server)['token'] ?? null) : null;
        $key = $data['api_key'] ?? $token;
        if ($key === null && $server !== null && rtrim($server->url, '/') === rtrim($data['url'], '/')) {
            $key = $server->api_key;
        }
        if (! filled($key)) {
            return response()->json(['message' => __('Enter the key for this address.')], 422);
        }
        try {
            $candidate = new MediaServer(['name' => $server->name ?? $type->label(), 'type' => $type,
                'url' => ServerHttp::checkedBase($data['url']), 'api_key' => $key, 'settings' => $server?->settings]);
            $info = IntegrationEngine::testMedia($candidate, includeLibraries: true);

            return response()->json(['name' => $info->name, 'version' => $info->version, 'libraries' => $info->libraryCount])->header('Cache-Control', 'private, no-store');
        } catch (MediaServerException $error) {
            return response()->json(['message' => $error->getMessage()], 422);
        }
    }

    public function remove(MediaServer $server): RedirectResponse
    {
        abort_unless(AdminRole::can(null, Permission::SERVERS), 403);
        $name = $server->name;
        $server->delete();
        Audit::log('server.deleted', null, ['name' => $name]);
        Inertia::flash('notice', __('Server removed from Clubarr.'));

        return to_route('filament.admin.studio.servers');
    }

    public function users(MediaServer $server, ExistingUsers $users): JsonResponse
    {
        abort_unless(AdminRole::can(null, Permission::SERVERS), 403);
        if (! $server->is_enabled) {
            return response()->json(['message' => 'Enable this server before scanning users.'], 409)->header('Cache-Control', 'private, no-store');
        }
        try {
            $rows = array_map(fn (RemoteUser $user) => [
                'id' => $user->id, 'name' => $user->username, 'email' => $user->email,
                'disabled' => $user->isDisabled, 'method' => $user->email !== null && filter_var($user->email, FILTER_VALIDATE_EMAIL) ? 'email' : 'claim',
            ], $users->unlinked($server, fresh: true, throwOnFailure: true));

            return response()->json(['users' => $rows])->header('Cache-Control', 'private, no-store');
        } catch (MediaServerException $error) {
            return response()->json(['message' => $error->getMessage()], 503);
        }
    }

    public function action(Request $request, MediaServer $server, ServerSync $sync, ExistingUsers $users, UserImport $import): RedirectResponse
    {
        abort_unless(AdminRole::can(null, Permission::SERVERS), 403);
        $data = $request->validate([
            'action' => ['required', Rule::in(['sync', 'sync-libraries', 'import', 'clean'])],
            'return_to' => ['nullable', Rule::in(['users', 'libraries'])],
        ]);
        if (! $server->is_enabled) {
            throw ValidationException::withMessages(['server' => 'Enable this server before running server tools.']);
        }
        try {
            if ($data['action'] === 'sync-libraries') {
                $count = $sync->syncLibraries($server);
                $notice = 'Library catalogue synchronized: '.$count.' libraries.';
                Audit::log('server.libraries_synced', $server, ['count' => $count]);
            } elseif ($data['action'] === 'sync') {
                $sync->check($server);
                $libraries = $sync->syncLibraries($server);
                $result = $sync->syncUsers($server);
                $notice = __(':libraries libraries loaded; :changed member accounts updated.', ['libraries' => $libraries, 'changed' => $result['changed']]);
                if ($result['held']) {
                    $notice .= ' '.__('Several users are missing. No accounts were removed.');
                } elseif ($result['removed'] > 0) {
                    $notice .= ' '.__(':count missing accounts removed from Clubarr.', ['count' => $result['removed']]);
                }
                if ($result['unlinked'] > 0) {
                    $notice .= ' '.__(':count users can be imported.', ['count' => $result['unlinked']]);
                }
            } else {
                $selection = $request->validate(['remote' => ['required', 'array', 'list', 'min:1', 'max:100'], 'remote.*' => ['required', 'string', 'distinct', 'max:200']]);
                $unlinked = array_values(array_filter($users->unlinked($server, fresh: true, throwOnFailure: true), fn (RemoteUser $user) => in_array($user->id, $selection['remote'], true)));
                if (count($unlinked) !== count($selection['remote'])) {
                    throw ValidationException::withMessages(['remote' => __('Some selected users are no longer available. Reload the server users before trying again.')]);
                }
                if ($data['action'] === 'import') {
                    $rows = $import->import($server, $unlinked);
                    Inertia::flash('imports', $rows);
                    $notice = __('Processed :count users.', ['count' => count($rows)]);
                } else {
                    $failed = 0;
                    $deleted = 0;
                    foreach ($unlinked as $user) {
                        try {
                            $server->driver()->delete($user->id, $user->username);
                            Audit::log('server.unlinked_deleted', $server, ['remote_username' => $user->username]);
                            $deleted++;
                        } catch (Throwable $error) {
                            report($error);
                            $failed++;
                        }
                    }
                    $notice = __(':deleted deleted, :failed failed.', compact('deleted', 'failed'));
                    try {
                        $sync->syncUsers($server);
                    } catch (MediaServerException $error) {
                        report($error);
                    }
                }
                Cache::forget('clubarr:remote-users:'.$server->id);
            }
        } catch (MediaServerException $error) {
            throw ValidationException::withMessages(['server' => $error->getMessage()]);
        }

        Inertia::flash('notice', $notice);

        return to_route(match ($data['return_to'] ?? null) {
            'users' => 'filament.admin.studio.servers.accounts',
            'libraries' => 'filament.admin.studio.servers.libraries',
            default => 'filament.admin.studio.servers.edit',
        }, $server);
    }
}
