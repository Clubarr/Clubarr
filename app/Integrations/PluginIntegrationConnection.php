<?php

namespace App\Integrations;

use App\MediaServers\MediaServerException;
use App\MediaServers\ServerHttp;
use App\Plugins\Sdk\IntegrationAdapter;

/** Server-side connection; never serialize credentials into an Inertia response. */
final readonly class PluginIntegrationConnection
{
    public function __construct(
        public string $id,
        public string $plugin,
        public IntegrationAdapter $adapter,
        private string $url,
        private string $key,
    ) {}

    public function base(): ?string
    {
        if ($this->key === '') {
            return null;
        }
        try {
            return ServerHttp::checkedBase($this->url);
        } catch (MediaServerException) {
            return null;
        }
    }

    /** @return list<string> */
    public function capabilities(): array
    {
        return array_values(array_unique([...$this->adapter->capabilities, 'connection_test']));
    }

    public function client(): ServerHttp
    {
        $base = $this->base() ?? throw new MediaServerException(__('Configure the integration first.'));
        $headers = $this->adapter->auth === 'bearer' ? ['Authorization' => 'Bearer '.$this->key] : ['X-Api-Key' => $this->key];

        return new ServerHttp($base, $headers, $this->id);
    }

    /** Transport-level test only; a 2xx is not proof of provider-specific capabilities. */
    public function probe(): void
    {
        $this->client()->send('GET', $this->adapter->probePath);
    }
}
