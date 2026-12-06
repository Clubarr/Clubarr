<?php

namespace App\Automation\Nodes\Actions;

use App\Automation\RunContext;
use App\Services\AccessManager;

/** Gives the member these libraries on a server, or all of them. Plex, Jellyfin and Emby; Silo sets libraries only in its claim links. */
final class SetLibraries extends OnServerAccount
{
    public function key(): string
    {
        return 'action.set_libraries';
    }

    public function label(): string
    {
        return 'Set libraries on a server';
    }

    public function description(): string
    {
        return 'Choose which libraries the member sees on a server.';
    }

    public function destructive(): bool
    {
        return true;
    }

    protected function needs(): array
    {
        return ['libraries.set'];
    }

    public function settings(): array
    {
        return [...parent::settings(),
            ['name' => 'all', 'label' => 'All libraries', 'type' => 'boolean', 'default' => false],
            ['name' => 'libraries', 'label' => 'Libraries', 'type' => 'libraries', 'depends' => 'server', 'show' => ['all' => false]],
        ];
    }

    public function validate(array $config): array
    {
        $errors = parent::validate($config);
        if (! ($config['all'] ?? false) && empty($config['libraries'])) {
            $errors[] = __('Choose libraries, or all libraries.');
        }

        return $errors;
    }

    /** @param array<string, mixed> $config @return list<string>|null */
    private function chosen(array $config): ?array
    {
        return ($config['all'] ?? false) ? null : array_values(array_map('strval', (array) ($config['libraries'] ?? [])));
    }

    public function run(RunContext $context, array $config): array
    {
        $account = $this->account($context, $config);
        $ids = $this->chosen($config);
        app(AccessManager::class)->changeLibraries($account, $ids);

        return ['summary' => $ids === null ? __('All libraries on :server', ['server' => $account->mediaServer->name])
            : trans_choice(':count library on :server|:count libraries on :server', count($ids), ['server' => $account->mediaServer->name])];
    }

    public function preview(RunContext $context, array $config): string
    {
        $account = $this->account($context, $config);
        $ids = $this->chosen($config);
        $names = $ids === null ? __('all libraries') : $account->mediaServer->libraries()->whereIn('external_id', $ids)->pluck('name')->implode(', ');

        return __('Would give :user on :server: :libraries', ['user' => $account->remote_username, 'server' => $account->mediaServer->name, 'libraries' => $names ?: __('no libraries')]);
    }
}
