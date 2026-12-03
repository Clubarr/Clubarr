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
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class AdminMemberBatchController
{
    public function export(MemberExport $export): StreamedResponse
    {
        abort_unless(AdminRole::full(), 403);
        Audit::log('members.exported');
        $stream = $export->stream();

        return response()->streamDownload(function () use ($stream) {
            fpassthru($stream);
            fclose($stream);
        }, 'members-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function update(Request $request, MemberAdmin $access, GroupRules $rules): RedirectResponse
    {
        abort_unless($request->user()?->is_admin, 403);
        $data = $request->validate([
            'action' => ['required', Rule::in(['extend', 'set-end', 'clear-end', 'enable', 'disable', 'add-group', 'remove-group', 'message', 'remove'])],
            'members' => ['required', 'array', 'list', 'min:1', 'max:20'],
            'members.*' => ['required', 'integer', 'distinct'],
        ]);
        $action = $data['action'];
        $groupAction = in_array($action, ['add-group', 'remove-group'], true);
        abort_if($groupAction && ! AdminRole::full(), 403);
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
                $failures[] = $member->name.' — '.implode(', ', $issues);
            }
        }

        if ($group !== null) {
            Audit::log($action === 'add-group' ? 'group.members_added' : 'group.members_removed', $group, ['count' => $members->count()]);
        }
        if ($action === 'message') {
            Audit::log('message.mailed_selected', null, ['members' => $members->count(), 'title' => $fields['subject']]);
        }
        Inertia::flash('notice', $failures === []
            ? trans_choice('Action completed for one member.|Action completed for :count members.', $members->count())
            : __('Some servers could not be changed.')."\n".implode("\n", $failures));

        return back();
    }
}
