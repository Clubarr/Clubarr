<?php

namespace App\Automation\Nodes\Actions;

use App\Automation\ActionFailed;
use App\Automation\RunContext;
use App\Models\User;
use App\Services\Audit;
use App\Support\Permission;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Sets a finite, explicit member override without changing access or existing requests. */
final class SetRequestQuota extends OnMember
{
    public function key(): string
    {
        return 'action.set_request_quota';
    }

    public function label(): string
    {
        return 'Set request quota';
    }

    public function description(): string
    {
        return 'Set a fixed request limit for the member, overriding group defaults. Always requires approval.';
    }

    public function category(): string
    {
        return 'requests';
    }

    public function permissions(): array
    {
        return [Permission::MEMBERS_MANAGE, Permission::REQUESTS];
    }

    public function destructive(): bool
    {
        return true;
    }

    public function settings(): array
    {
        return [['name' => 'limit', 'label' => 'Request quota', 'type' => 'number', 'required' => true, 'min' => 0, 'max' => 1000, 'default' => 5]];
    }

    public function validate(array $config): array
    {
        $errors = parent::validate($config);
        if (($config['require_approval'] ?? null) !== true) {
            $errors[] = __('Changing a request quota requires approval.');
        }

        return $errors;
    }

    public function run(RunContext $context, array $config): array
    {
        if ($context->run->approved_at === null) {
            throw ActionFailed::permanent(__('Changing a request quota requires approval.'));
        }
        $id = $context->memberOrFail()->id;
        $limit = (int) $config['limit'];
        Cache::lock('clubarr:request-quota:'.$id, 180)->block(2, function () use ($id, $limit): void {
            DB::transaction(function () use ($id, $limit): void {
                $member = User::query()->where('is_admin', false)->lockForUpdate()->find($id);
                if ($member === null) {
                    throw ActionFailed::permanent(__('This step needs a member, and the run has none.'));
                }
                $member->forceFill([
                    'request_limit' => $limit,
                    'request_overrides' => array_values(array_unique([...($member->request_overrides ?? []), 'request_limit'])),
                ]);
                $changes = array_keys($member->getDirty());
                if ($changes !== []) {
                    $member->save();
                    Audit::log('member.updated', $member, ['changed' => $changes, 'by' => 'workflow']);
                }
            });
        });

        return ['summary' => __('Request quota set to :count', ['count' => $limit])];
    }

    public function preview(RunContext $context, array $config): string
    {
        if ($context->memberOrFail()->is_admin) {
            throw ActionFailed::permanent(__('This step needs a member, and the run has none.'));
        }

        return __('Would set request quota to :count with a member override', ['count' => (int) $config['limit']]);
    }
}
