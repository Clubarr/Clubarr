<?php

namespace App\Support;

use App\Automation\Nodes\Triggers\EventTrigger;
use App\Models\ApiKey;
use App\Plugins\Sdk\Extensions;

/** The OpenAPI 3.1 description of /api/v1: the core endpoints and those enabled plugins add, each with the scope it needs. */
final class OpenApi
{
    /** @return array<string, mixed> */
    public static function document(): array
    {
        $op = fn (string $summary, string $scope, array $extra = []) => ['summary' => $summary, 'security' => [['bearer' => []]], 'x-scope' => $scope,
            'responses' => ['200' => ['description' => 'OK'], '401' => ['description' => 'No or unknown key'], '403' => ['description' => 'The key lacks the scope '.$scope], '429' => ['description' => 'Too many requests']]] + $extra;
        $paths = [
            '/status' => ['get' => $op('Members, servers and open invitations, counted', 'status:read')],
            '/health' => ['get' => $op('Overall health and each part\'s status, for monitors', 'status:read')],
            '/members' => ['get' => $op('Members, 50 a page', 'members:read', ['parameters' => [['name' => 'page', 'in' => 'query', 'schema' => ['type' => 'integer', 'minimum' => 1]]]])],
            '/invitations' => [
                'get' => $op('Templates and open invitations', 'invitations:read'),
                'post' => $op('Make an invitation from a template (the link is returned once)', 'invitations:write', ['requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => [
                    'type' => 'object', 'required' => ['template_id'], 'properties' => ['template_id' => ['type' => 'integer'], 'label' => ['type' => 'string', 'maxLength' => 100], 'email' => ['type' => 'string', 'format' => 'email']]]]]]]),
            ],
            '/webhooks' => [
                'get' => $op('Webhook endpoints (without secrets)', 'webhooks:manage'),
                'post' => $op('Add a webhook endpoint; its secret is returned once', 'webhooks:manage', ['requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => [
                    'type' => 'object', 'required' => ['name', 'url', 'events'], 'properties' => ['name' => ['type' => 'string', 'maxLength' => 80], 'url' => ['type' => 'string', 'format' => 'uri'],
                        'events' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => ['*', ...array_keys(EventTrigger::EVENTS)]]]]]]]]]),
            ],
            '/webhooks/{id}' => ['delete' => $op('Remove a webhook endpoint', 'webhooks:manage', ['parameters' => [['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']]]])],
        ];
        foreach (app(Extensions::class)->apiRoutes() as $route) {
            $paths['/plugins/'.$route['plugin'].'/'.$route['path']][strtolower($route['method'])] = $op('Added by the plugin '.$route['plugin'], $route['scope'], ['tags' => ['plugins']]);
        }

        return [
            'openapi' => '3.1.0',
            'info' => ['title' => 'Clubarr API', 'version' => '1', 'x-clubarr' => config('clubarr.version'),
                'description' => 'Bearer API keys made under API keys. A key without scopes can read and, when allowed, invite (as before scopes). Webhooks are signed: X-Clubarr-Signature = "sha256=" + HMAC-SHA256(secret, X-Clubarr-Timestamp + "." + body).'],
            'servers' => [['url' => url('/api/v1')]],
            'components' => ['securitySchemes' => ['bearer' => ['type' => 'http', 'scheme' => 'bearer']]],
            'x-scopes' => ApiKey::SCOPES,
            'x-webhook-events' => array_map(fn (array $e) => $e[0], EventTrigger::EVENTS) + ['workflow.webhook' => 'Sent by a workflow\'s "Send to a webhook" step', 'webhook.test' => 'A test from the Webhooks page'],
            'paths' => $paths,
        ];
    }
}
