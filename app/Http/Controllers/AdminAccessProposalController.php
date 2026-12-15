<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Access\ManualAccessRules;
use App\Support\AdminRole;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class AdminAccessProposalController
{
    public function store(Request $request, User $member, ManualAccessRules $rules): RedirectResponse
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

    private function authorize(Request $request, User $member): User
    {
        $actor = $request->user();
        abort_unless($actor instanceof User && AdminRole::full($actor) && ! $member->is_admin, 403);

        return $actor;
    }
}
