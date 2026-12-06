<?php

namespace App\Automation\Nodes\Actions;

use App\Automation\Action;
use App\Automation\ActionFailed;
use App\Automation\RunContext;
use App\Integrations\Seerr;
use App\Models\MediaRequest;
use App\Services\Audit;
use App\Support\Permission;

/**
 * Approves or declines the Seerr request that started the run ("A member
 * made a request in Seerr"). Only requests made through Clubarr have the id.
 */
final class DecideSeerrRequest extends Action
{
    public function key(): string
    {
        return 'action.seerr_decide';
    }

    public function label(): string
    {
        return 'Approve or decline in Seerr';
    }

    public function description(): string
    {
        return 'Approve or decline the Seerr request that started this workflow.';
    }

    public function permissions(): array
    {
        return [Permission::REQUESTS];
    }

    public function category(): string
    {
        return 'requests';
    }

    public function subject(): string
    {
        return 'user';
    }

    public function settings(): array
    {
        return [['name' => 'decision', 'label' => 'Decision', 'type' => 'select', 'required' => true, 'default' => 'approve',
            'options' => ['approve' => 'Approve', 'decline' => 'Decline']]];
    }

    private function request(RunContext $context): MediaRequest
    {
        $id = $context->event()['meta']['request'] ?? null;
        $request = is_numeric($id) ? MediaRequest::query()->where('user_id', $context->memberOrFail()->id)->find((int) $id) : null;
        if ($request === null || $request->seerr_request_id === null) {
            throw ActionFailed::permanent(__('This step works only on a Seerr request made through Clubarr.'));
        }

        return $request;
    }

    public function run(RunContext $context, array $config): array
    {
        $request = $this->request($context);
        $seerr = Seerr::fromSettings() ?? throw ActionFailed::permanent(__('Seerr is not set up.'));
        $approve = ($config['decision'] ?? 'approve') === 'approve';
        $seerr->decide((int) $request->seerr_request_id, $approve);
        if (! $approve) {
            $request->forceFill(['status' => 'declined'])->save();
        }
        Audit::log($approve ? 'request.approved' : 'request.declined', $request, ['title' => $request->title, 'by' => 'workflow']);

        return ['summary' => $approve ? __('Approved in Seerr: :title', ['title' => $request->title]) : __('Declined in Seerr: :title', ['title' => $request->title])];
    }

    public function preview(RunContext $context, array $config): string
    {
        $request = $this->request($context);

        return ($config['decision'] ?? 'approve') === 'approve' ? __('Would approve ":title" in Seerr', ['title' => $request->title]) : __('Would decline ":title" in Seerr', ['title' => $request->title]);
    }
}
