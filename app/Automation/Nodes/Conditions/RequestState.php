<?php

namespace App\Automation\Nodes\Conditions;

use App\Automation\Condition;
use App\Automation\RunContext;
use App\Models\MediaRequest;
use App\Support\Permission;

/** Tests the local request attached to a run, not the remote provider. */
final class RequestState extends Condition
{
    public function key(): string
    {
        return 'condition.request_state';
    }

    public function label(): string
    {
        return 'Request status';
    }

    public function description(): string
    {
        return 'Check the saved status of the request that started the workflow.';
    }

    public function category(): string
    {
        return 'requests';
    }

    public function permissions(): array
    {
        return [Permission::REQUESTS];
    }

    public function subject(): string
    {
        return 'user';
    }

    public function fields(): array
    {
        return [['name' => 'state', 'label' => 'Status', 'type' => 'select', 'required' => true, 'default' => 'processing',
            'options' => ['queued' => 'Queued', 'processing' => 'Processing', 'partial' => 'Partial', 'available' => 'Available',
                'declined' => 'Declined', 'cancelled' => 'Cancelled', 'expired' => 'Expired']]];
    }

    public function test(RunContext $context, array $config): bool
    {
        $request = $context->subject instanceof MediaRequest ? $context->subject->fresh() : null;
        if ($request === null && ($context->event()['action'] ?? null) === 'request.made') {
            $id = $context->event()['meta']['request'] ?? null;
            $member = $context->member();
            if ($member !== null && is_numeric($id)) {
                $request = MediaRequest::query()->where('user_id', $member->id)->find((int) $id);
            }
        }

        return $request !== null && $request->status !== null && $request->status === ($config['state'] ?? 'processing');
    }
}
