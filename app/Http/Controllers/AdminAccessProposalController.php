<?php

namespace App\Http\Controllers;

use App\MediaServers\MediaServerException;
use App\Models\User;
use App\Services\Access\AccessCoordinator;
use App\Services\Access\AccessRenewalRules;
use App\Services\Access\AccessTransitionState;
use App\Services\Access\LegacyAccessShadow;
use App\Services\Access\ManualAccessRules;
use App\Support\AdminRole;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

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
            'kind' => ['required', Rule::in(['free_grant', 'trial', 'exception_allow', 'exception_deny'])],
            'server' => ['required', 'integer', 'min:1'],
            'scope' => ['required', Rule::in(['all', 'library'])],
            'library' => ['exclude_unless:scope,library', 'required', 'string', 'max:255'],
            'start' => ['required', 'integer', 'between:1,253402300799'],
            'offer' => ['exclude_unless:kind,trial', 'required', 'string', 'max:80', 'regex:/\A[a-z0-9][a-z0-9._-]{0,79}\z/'],
            'end' => ['required_if:kind,trial', 'nullable', 'integer', 'between:1,253402300799', 'gt:start'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);
        $library = $data['scope'] === 'all' ? null : $data['library'];
        $start = (int) $data['start'];
        $end = isset($data['end']) ? (int) $data['end'] : null;
        if ($data['kind'] === 'trial') {
            $rules->grantTrial($actor->id, $member->id, (int) $data['server'], $library === null ? null : [$library], $start, (int) $end, $data['offer'], $data['reason'], $data['key']);
        } elseif ($data['kind'] === 'free_grant') {
            $rules->grantFree($actor->id, $member->id, (int) $data['server'], $library === null ? null : [$library], $start, $end, $data['reason'], $data['key']);
        } else {
            $rules->exception($actor->id, $member->id, (int) $data['server'], $library, substr($data['kind'], 10), $start, $end, $data['reason'], $data['key']);
        }

        return redirect()->route('filament.admin.studio.members.detail', $member);
    }

    public function renewal(Request $request, User $member, AccessRenewalRules $renewals): RedirectResponse
    {
        return $this->reviewed($request, $member, function (User $locked) use ($request, $renewals): RedirectResponse {
            $actor = $this->authorize($request, $locked);
            $data = $request->validate([
                'membership' => ['required', 'integer', 'min:1'],
                'version' => ['required', 'integer', 'min:1'],
                'enabled' => ['required', 'boolean'],
                'reason' => ['required', 'string', 'max:1000'],
            ]);
            $version = DB::table('access_memberships')->where('user_id', $locked->id)->where('id', $data['membership'])->value('version');
            abort_unless($version !== null && (int) $version === (int) $data['version'], 409);
            $renewals->setOptIn($actor->id, $locked->id, (int) $data['membership'], (bool) $data['enabled'], $data['reason']);

            return redirect()->route('filament.admin.studio.members.detail', $locked);
        });
    }

    public function checkpoint(Request $request, User $member, AccessTransitionState $states): RedirectResponse
    {
        return $this->reviewed($request, $member, function (User $locked) use ($request, $states): RedirectResponse {
            $data = $request->validate(['revision' => ['required', 'string', 'regex:/\A[0-9a-f]{64}\z/']]);
            $states->checkpoint($locked->id, $data['revision']);

            return redirect()->route('filament.admin.studio.members.detail', $locked);
        });
    }

    public function activate(Request $request, User $member, AccessTransitionState $states): RedirectResponse
    {
        $actor = $this->authorize($request, $member);
        $data = $request->validate([
            'revision' => ['required', 'string', 'regex:/\A[0-9a-f]{64}\z/'],
            'confirmed' => ['required', 'accepted'],
            'pins' => ['required', 'array', 'min:1', 'max:100'],
            'pins.*' => ['required', 'string', 'max:255'],
        ]);
        try {
            $states->activate($member->id, $data['revision'], $data['pins'], actorId: $actor->id);
        } catch (MediaServerException $error) {
            throw ValidationException::withMessages(['access' => $error->getMessage()]);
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
