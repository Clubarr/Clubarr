<?php

namespace App\Security;

use App\Enums\AccountStatus;
use App\MediaServers\Contracts\LimitsStreaming;
use App\Models\AccessPolicy;
use App\Models\User;
use App\Services\Audit;
use Throwable;

/**
 * Has Jellyfin and Emby enforce a member's transcode, Direct Stream and
 * bitrate rules themselves, by setting them on the member's server user.
 * Only rules from enforcing policies (not monitor, not dry-run) are pushed,
 * and only those rules: anything a policy doesn't set stays as the server
 * has it. Removing a rule later does not undo it on the server; set the
 * rule to "allowed" to lift it.
 */
final class StreamingLimits
{
    public const RULES = ['transcode', 'direct_stream', 'max_bitrate_kbps'];

    public function __construct(private PolicyEngine $engine) {}

    /** @return array{applied: list<string>, failed: list<string>} server names */
    public function apply(User $user): array
    {
        $applied = [];
        $failed = [];
        foreach ($user->serverAccounts()->with('mediaServer')->where('status', AccountStatus::Active)->whereNotNull('remote_id')->get() as $account) {
            $driver = $account->mediaServer->driver();
            if (! $driver instanceof LimitsStreaming) {
                continue;
            }
            $limits = [];
            foreach ($this->engine->effective($user, $account->media_server_id)['rules'] as $rule => $set) {
                if (in_array($rule, self::RULES, true) && $set['policy']->mode === AccessPolicy::ENFORCE && ! $set['policy']->dry_run) {
                    $limits[$rule] = $set['value'];
                }
            }
            if ($limits === []) {
                continue;
            }
            try {
                $driver->limitStreaming((string) $account->remote_id, $limits);
                $applied[] = $account->mediaServer->name;
                Audit::log('security.limits_applied', $account, ['server' => $account->mediaServer->name, 'limits' => $limits]);
            } catch (Throwable $e) {
                $failed[] = $account->mediaServer->name.': '.mb_substr($e->getMessage(), 0, 150);
            }
        }

        return ['applied' => $applied, 'failed' => $failed];
    }

    /** @return array{members: int, failed: list<string>} */
    public function applyAll(): array
    {
        $this->engine->forget();
        $members = 0;
        $failed = [];
        foreach (User::query()->with('groups')->where('is_admin', false)->whereHas('serverAccounts', fn ($q) => $q->where('status', AccountStatus::Active))->cursor() as $user) {
            $result = $this->apply($user);
            $members += $result['applied'] === [] ? 0 : 1;
            array_push($failed, ...$result['failed']);
        }

        return ['members' => $members, 'failed' => $failed];
    }
}
