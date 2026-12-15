<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Access\AccessCoordinator;
use App\Services\Access\LegacyAccessShadow;
use App\Services\Access\ManualAccessRules;
use App\Support\AdminRole;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class AdminAccessProposalController
{
    public function import(Request $request, User $member, LegacyAccessShadow $shadow): RedirectResponse
    {
        return $this->reviewed($request, $member, function (User $locked) use ($shadow): RedirectResponse {
            abort_if(DB::table('access_member_states')->where('user_id', $locked->id)->where('authority', 'engine')->exists(), 409);
            $shadow->import($locked->id);

            return redirect()->route('filament.admin.studio.members.detail', $locked);
        });
    }

    public function store(Request $request, User $member, ManualAccessRules $rules): RedirectResponse
    {
        return $this->reviewed($request, $member, fn (User $locked) => $this->storeRule($request, $locked, $rules));
    }

    private function storeRule(Request $request, User $member, ManualAccessRules $rules): RedirectResponse
    {
        $actor = $this->authorize($request, $member);
        $data = $request->validate([
            'key' => ['required', 'uuid'],
            'kind' => ['required', Rule::in(['free_grant', 'exception_allow', 'exception_deny'])],
            'server' => ['required', 'integer', 'min:1'],
            'scope' => ['required', Rule::in(['all', 'library'])],
            'library' => ['exclude_unless:scope,library', 'required', 'string', 'max:255'],
            'start' => ['required', 'integer', 'between:1,253402300799'],
            'end' => ['nullable', 'integer', 'between:1,253402300799', 'gt:start'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);
        $library = $data['scope'] === 'all' ? null : $data['library'];
        $start = (int) $data['start'];
        $end = isset($data['end']) ? (int) $data['end'] : null;
        if ($data['kind'] === 'free_grant') {
            $rules->grantFree($actor->id, $member->id, (int) $data['server'], $library === null ? null : [$library], $start, $end, $data['reason'], $data['key']);
        } else {
            $rules->exception($actor->id, $member->id, (int) $data['server'], $library, substr($data['kind'], 10), $start, $end, $data['reason'], $data['key']);
        }

        return redirect()->route('filament.admin.studio.members.detail', $member);
    }

    public function cancel(Request $request, User $member, ManualAccessRules $rules): RedirectResponse
    {
        return $this->reviewed($request, $member, fn (User $locked) => $this->cancelRule($request, $locked, $rules));
    }

    private function cancelRule(Request $request, User $member, ManualAccessRules $rules): RedirectResponse
    {
        $actor = $this->authorize($request, $member);
        $data = $request->validate([
            'key' => ['required', 'uuid'],
            'kind' => ['required', Rule::in(['free_grant', 'exception_allow', 'exception_deny'])],
            'record' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);
        $rules->cancel($actor->id, $member->id, $data['kind'], (int) $data['record'], $data['reason'], $data['key']);

        return redirect()->route('filament.admin.studio.members.detail', $member);
    }

    private function reviewed(Request $request, User $member, callable $write): RedirectResponse
    {
        $this->authorize($request, $member);

        return DB::transaction(function () use ($request, $member, $write): RedirectResponse {
            $locked = app(AccessCoordinator::class)->requireMember($member->id);
            $live = DB::table('access_member_states')->where('user_id', $member->id)->where('authority', 'engine')->value('version');
            abort_unless(($live === null && ! $request->filled('liveVersion'))
                || ($live !== null && config('clubarr.access_engine') === true && $request->integer('liveVersion') === (int) $live), 409);

            return $write($locked);
        });
    }

    private function authorize(Request $request, User $member): User
    {
        $actor = $request->user();
        abort_unless($actor instanceof User && AdminRole::full($actor) && ! $member->is_admin, 403);

        return $actor;
    }
}
