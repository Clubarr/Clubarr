<?php

namespace App\Http\Controllers;

use App\Models\MemberGroup;
use App\Models\User;
use App\Services\Audit;
use App\Services\GroupRules;
use App\Services\MemberAdmin;
use App\Services\MemberExport;
use App\Services\MemberRequests;
use App\Services\SiteSettings;
use App\Support\AdminRole;
use App\Support\Permission;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class AdminMemberBatchController
{
    public function export(MemberExport $export): StreamedResponse
    {
        abort_unless(AdminRole::can(null, Permission::MEMBERS_EXPORT), 403);
        Audit::log('members.exported');
        $stream = $export->stream();

        return response()->streamDownload(function () use ($stream) {
            fpassthru($stream);
            fclose($stream);
        }, 'members-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function update(Request $request, MemberAdmin $access, GroupRules $rules): RedirectResponse
    {
        abort_unless(AdminRole::can($request->user(), Permission::MEMBERS_MANAGE), 403);
        $actor = (int) $request->user()->getAuthIdentifier();
        if ($request->has('retry')) {
            $data = $request->validate(['retry' => ['required', 'uuid']]);

            return $this->retry($access, $actor, $data['retry']);
        }
        $data = $request->validate([
            'action' => ['required', Rule::in(['extend', 'set-end', 'clear-end', 'enable', 'disable', 'add-group', 'remove-group', 'message', 'remove'])],
            'members' => ['required', 'array', 'list', 'min:1', 'max:20'],
            'members.*' => ['required', 'integer', 'distinct'],
        ]);
        $action = $data['action'];
        $groupAction = in_array($action, ['add-group', 'remove-group'], true);
        abort_if($groupAction && ! AdminRole::can(null, Permission::MEMBERS_GROUPS), 403);
        abort_if($action === 'message' && app(SiteSettings::class)->get('mail_enabled') !== '1', 403);
        $fields = $request->validate([
            'days' => ['exclude_unless:action,extend', 'required', 'integer', 'between:1,3650'],
            'until' => ['exclude_unless:action,set-end', 'required', 'date_format:Y-m-d\TH:i'],
            'group' => [Rule::excludeIf(! $groupAction), 'required', 'integer', 'exists:member_groups,id'],
            'subject' => ['exclude_unless:action,message', 'required', 'string', 'max:120'],
            'body' => ['exclude_unless:action,message', 'required', 'string', 'max:4000'],
        ]);

        $members = User::where('is_admin', false)->whereKey($data['members'])->orderBy('id')->get();
        if ($members->count() !== count($data['members'])) {
            throw ValidationException::withMessages(['members' => __('Some selected accounts are no longer available. Refresh and select members again.')]);
        }

        $group = $groupAction ? MemberGroup::findOrFail($fields['group']) : null;
        $failures = [];
        foreach ($members as $member) {
            if ($action === 'message') {
                MemberRequests::tell($member, $fields['subject'], $fields['body']);

                continue;
            }
            if ($group !== null) {
                if ($action === 'add-group') {
                    $member->groups()->syncWithoutDetaching([$group->id]);
                    $rules->apply($member);
                } else {
                    $member->groups()->detach($group->id);
                }

                continue;
            }

            $issues = match ($action) {
                'extend' => $access->setEnd($member, ($member->access_expires_at?->isFuture() ? $member->access_expires_at->copy() : now())->addDays($fields['days'])),
                'set-end' => $access->setEnd($member, Carbon::parse($fields['until'])),
                'clear-end' => $access->setEnd($member, null),
                'enable' => $access->enable($member),
                'disable' => $access->disable($member),
                'remove' => $access->remove($member),
                default => [],
            };
            if ($issues !== []) {
                $failures[$member->id] = $this->failure($member, $issues);
            }
        }

        if ($group !== null) {
            Audit::log($action === 'add-group' ? 'group.members_added' : 'group.members_removed', $group, ['count' => $members->count()]);
        }
        if ($action === 'message') {
            Audit::log('message.mailed_selected', null, ['members' => $members->count(), 'title' => $fields['subject']]);
        }
        $this->result($actor, $action, $members->count(), $failures);

        return back();
    }

    private function retry(MemberAdmin $access, int $actor, string $token): RedirectResponse
    {
        $key = 'clubarr:member-batch:'.$actor.':'.$token;
        $batch = Cache::lock($key.':lock', 30)->get(fn () => Cache::pull($key));
        if (! is_array($batch)) {
            Inertia::flash('notice', __('This retry has expired or was already used. Review current access on the member page.'));

            return back(303);
        }

        $failures = [];
        $skipped = 0;
        $members = User::where('is_admin', false)->whereKey(array_keys($batch['members']))->get()->keyBy('id');
        foreach ($batch['members'] as $id => $state) {
            $member = $members->get($id);
            if ($member === null || $this->memberState($member) !== $state) {
                $skipped++;

                continue;
            }
            $issues = $access->retry($member, $batch['action']);
            if ($issues !== []) {
                $failures[$id] = $this->failure($member, $issues);
            }
        }
        $this->result($actor, $batch['action'], count($batch['members']) - $skipped, $failures, $skipped);

        return back(303);
    }

    private function memberState(User $member): array
    {
        return ['disabled' => $member->disabled_at?->timestamp, 'end' => $member->access_expires_at?->timestamp];
    }

    private function failure(User $member, array $issues): array
    {
        return [
            'state' => $this->memberState($member),
            'member' => $member->name, 'issues' => $issues,
            'url' => route('filament.admin.studio.members.detail', $member),
        ];
    }

    private function result(int $actor, string $action, int $attempted, array $failures, int $skipped = 0): void
    {
        Inertia::flash('notice', trans_choice('Action completed for one member.|Action completed for :count members.', $attempted - count($failures))
            .($skipped > 0 ? ' '.__(':count skipped because their account or access settings changed.', ['count' => $skipped]) : ''));
        if ($failures === []) {
            return;
        }

        $token = (string) Str::uuid();
        Cache::put('clubarr:member-batch:'.$actor.':'.$token, [
            'action' => $action, 'members' => array_map(fn (array $failure) => $failure['state'], $failures),
        ], now()->addMinutes(15));
        Inertia::flash('memberBatchFailures', ['retry' => $token, 'rows' => array_values(array_map(fn (array $failure) => [
            'member' => $failure['member'], 'issues' => $failure['issues'], 'url' => $failure['url'],
        ], $failures))]);
    }
}
