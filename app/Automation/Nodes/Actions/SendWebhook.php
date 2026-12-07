<?php

namespace App\Automation\Nodes\Actions;

use App\Automation\Action;
use App\Automation\ActionFailed;
use App\Automation\RunContext;
use App\Models\WebhookEndpoint;
use App\Services\Webhooks;

/** Posts to one of the webhooks set up under API → Webhooks (signed, retried, in its history). */
final class SendWebhook extends Action
{
    public function key(): string
    {
        return 'action.send_webhook';
    }

    public function label(): string
    {
        return 'Send to a webhook';
    }

    public function description(): string
    {
        return 'Post the run\'s event, member and workflow to a webhook you set up under Webhooks, signed and retried.';
    }

    public function category(): string
    {
        return 'notify';
    }

    public function settings(): array
    {
        return [['name' => 'endpoint', 'label' => 'Webhook', 'type' => 'select', 'required' => true,
            'options' => WebhookEndpoint::query()->orderBy('name')->pluck('name', 'id')->mapWithKeys(fn ($name, $id) => [(string) $id => $name])->all()]];
    }

    public function run(RunContext $context, array $config): array
    {
        $endpoint = WebhookEndpoint::query()->whereKey((int) $config['endpoint'])->where('enabled', true)->first();
        if ($endpoint === null) {
            throw ActionFailed::permanent(__('The webhook is gone or turned off.'));
        }
        $member = $context->member();
        $delivery = Webhooks::queue($endpoint, 'workflow.webhook', [
            'workflow' => ['id' => $context->run->workflow_id, 'name' => $context->run->workflow->name, 'run' => $context->run->id],
            'member' => $member === null ? null : ['id' => $member->id, 'name' => $member->name],
            'event' => $context->event(),
        ]);

        return ['summary' => __('Sent to :name (delivery :id)', ['name' => $endpoint->name, 'id' => $delivery->uuid])];
    }

    public function preview(RunContext $context, array $config): string
    {
        $name = WebhookEndpoint::query()->whereKey((int) $config['endpoint'])->value('name');

        return $name === null ? __('Would fail: the webhook is gone') : __('Would post to :name', ['name' => $name]);
    }
}
