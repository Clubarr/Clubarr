<?php

namespace App\Services;

use App\Models\MemberGroup;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Applies the rules of a member's groups: no end to access, streams at the
 * same time, requests per week, may request. With several groups the most
 * generous wins; what no group sets is left as it is.
 */
class GroupRules
{
    public function apply(User $user): void
    {
        if ($this->applyLocal($user)) {
            app(AccessManager::class)->enableAll($user);
        }
    }

    /** Apply only database rules, returning whether disabled accounts need remote enablement. */
    public function applyLocal(User $user): bool
    {
        return DB::transaction(function () use ($user): bool {
            $locked = User::query()->lockForUpdate()->find($user->id);
            if ($locked === null) {
                return false;
            }
            $user->setRawAttributes($locked->getAttributes(), true);

            return $this->applyRules($user);
        });
    }

    private function applyRules(User $user): bool
    {
        $groups = $user->groups()->get()->filter(fn (MemberGroup $g) => $g->hasRules());
        if ($groups->isEmpty()) {
            return false;
        }
        $changes = [];
        if ($groups->contains('no_end', true) && $user->access_expires_at !== null) {
            $changes['access_expires_at'] = null;
        }
        $streams = $groups->pluck('max_streams')->whereNotNull();
        if ($streams->isNotEmpty() && $streams->max() !== $user->max_streams) {
            $changes['max_streams'] = $streams->max();
        }
        foreach ($this->requestDefaults($groups) as $field => $value) {
            if (! in_array($field, $user->request_overrides ?? [], true) && $user->{$field} !== $value) {
                $changes[$field] = $value;
            }
        }
        if ($changes !== []) {
            $user->forceFill($changes)->save();
            Audit::log('member.group_rules', $user, ['changed' => array_keys($changes)]);
        }

        return array_key_exists('access_expires_at', $changes) && $user->disabled_at === null;
    }

    /** @param Collection<int, MemberGroup> $groups
     * @return array{request_limit?: int, seerr_access?: bool}
     */
    public function requestDefaults(Collection $groups): array
    {
        $defaults = [];
        $limits = $groups->pluck('request_limit')->whereNotNull();
        if ($limits->isNotEmpty()) {
            $defaults['request_limit'] = $limits->max();
        }
        $access = $groups->pluck('seerr_access')->whereNotNull();
        if ($access->isNotEmpty()) {
            $defaults['seerr_access'] = $access->contains(true);
        }

        return $defaults;
    }

    public function applyToGroup(MemberGroup $group): void
    {
        foreach ($group->users as $user) {
            $this->apply($user);
        }
    }
}
