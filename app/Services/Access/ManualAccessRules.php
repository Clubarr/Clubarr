<?php

namespace App\Services\Access;

use App\Models\Library;
use App\Models\User;
use App\Support\AdminRole;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Writes proposals only. No driver, scheduler or legacy access mutations. */
final class ManualAccessRules
{
    public function __construct(private AccessCoordinator $coordinator) {}

    /** Null explicitly means all libraries; an empty selection is not a grant. */
    public function grantFree(int $actorId, int $memberId, int $serverId, ?array $libraries, int $start, ?int $end, string $reason, string $key): int
    {
        return $this->createGrant($actorId, $memberId, $serverId, $libraries, $start, $end, $reason, $key, null);
    }

    /** Internal administrator-only trial proposal; offer keys must be stable. */
    public function grantTrial(int $actorId, int $memberId, int $serverId, ?array $libraries, int $start, int $end, string $offer, string $reason, string $key): int
    {
        if (preg_match('/\A[a-z0-9][a-z0-9._-]{0,79}\z/', $offer) !== 1) {
            $this->reject('A stable trial offer key is required.');
        }

        return $this->createGrant($actorId, $memberId, $serverId, $libraries, $start, $end, $reason, $key, $offer);
    }

    private function createGrant(int $actorId, int $memberId, int $serverId, ?array $libraries, int $start, ?int $end, string $reason, string $key, ?string $offer): int
    {
        if ($libraries !== null) {
            if ($libraries === [] || ! array_is_list($libraries)) {
                $this->reject('Choose at least one library or explicitly choose all.');
            }
            foreach ($libraries as $library) {
                if (! is_string($library) || trim($library) === '' || strlen($library) > 255) {
                    $this->reject('Invalid library identifier.');
                }
            }
            $libraries = array_values(array_unique($libraries));
            sort($libraries, SORT_STRING);
        }

        return $this->record($actorId, $memberId, $serverId, $libraries, 'free_grant', $start, $end, $reason, $key,
            function (User $member) use ($memberId, $serverId, $libraries, $start, $end, $key, $offer): int {
                $source = $offer === null ? 'manual' : 'trial';
                $sourceId = $offer === null ? $key : hash('sha256', $memberId.':'.$offer);
                if ($offer !== null && DB::table('access_memberships')->where('source_type', $source)->where('source_id', $sourceId)->exists()) {
                    $this->reject('This trial offer has already been used.');
                }
                $stamp = now();
                $id = (int) DB::table('access_memberships')->insertGetId([
                    'user_id' => $memberId, 'source_type' => $source, 'source_id' => $sourceId,
                    'is_trial' => $offer !== null, 'auto_renew' => false,
                    'price_kind' => 'free', 'status' => 'active', 'starts_at' => $start, 'ends_at' => $end,
                    'created_at' => $stamp, 'updated_at' => $stamp,
                ]);
                $this->coordinator->appendGrants($member, $id, $serverId, $libraries, $stamp);

                return $id;
            }, $offer);
    }

    public function exception(int $actorId, int $memberId, int $serverId, ?string $library, string $effect, int $start, ?int $end, string $reason, string $key): int
    {
        if (! in_array($effect, ['allow', 'deny'], true) || $library === '' || ($library !== null && strlen($library) > 255)) {
            $this->reject('Invalid exception scope.');
        }

        return $this->record($actorId, $memberId, $serverId, $library === null ? null : [$library], 'exception_'.$effect, $start, $end, $reason, $key,
            fn (User $member): int => (int) DB::table('access_exceptions')->insertGetId([
                'user_id' => $member->id, 'media_server_id' => $serverId, 'created_by' => $actorId,
                'library_id' => $library, 'effect' => $effect, 'reason' => trim($reason),
                'starts_at' => $start, 'ends_at' => $end, 'created_at' => now(), 'updated_at' => now(),
            ]));
    }

    /** Cancel a manual proposal, never a legacy import or paid membership. */
    public function cancel(int $actorId, int $memberId, string $kind, int $recordId, string $reason, string $key): void
    {
        $reason = trim($reason);
        if (! in_array($kind, ['free_grant', 'exception_allow', 'exception_deny'], true)
            || $recordId < 1 || ! Str::isUuid($key) || $reason === '' || mb_strlen($reason) > 1000) {
            $this->reject('Invalid cancellation.');
        }

        $payload = ['actor' => $actorId, 'member' => $memberId, 'kind' => $kind, 'record' => $recordId, 'reason' => $reason];
        $fingerprint = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));

        DB::transaction(function () use ($actorId, $memberId, $kind, $recordId, $key, $payload, $fingerprint): void {
            $this->lockMember($actorId, $memberId);
            $previous = DB::table('access_events')->where('source_type', 'manual_rule')->where('source_id', $key)->first();
            if ($previous !== null) {
                $details = json_decode((string) $previous->details, true, flags: JSON_THROW_ON_ERROR);
                if ($previous->kind !== 'cancelled' || ($details['fingerprint'] ?? null) !== $fingerprint) {
                    $this->reject('Request key already used with different details.');
                }

                return;
            }

            // Only records with a corresponding manual creation event can be cancelled here.
            $found = false;
            foreach (DB::table('access_events')->where('user_id', $memberId)->where('source_type', 'manual_rule')->where('kind', $kind)->get() as $event) {
                $details = json_decode((string) $event->details, true, flags: JSON_THROW_ON_ERROR);
                if (($details['record_id'] ?? null) === $recordId) {
                    $found = true;
                    break;
                }
            }
            if (! $found) {
                $this->reject('Manual proposal not found.');
            }

            $this->coordinator->invalidate($memberId);
            if ($kind === 'free_grant') {
                $affected = DB::table('access_memberships')->where('user_id', $memberId)->where('id', $recordId)
                    ->whereIn('source_type', ['manual', 'trial'])->where('price_kind', 'free')->where('status', 'active')
                    ->update(['status' => 'revoked', 'auto_renew' => false, 'version' => DB::raw('version + 1'), 'updated_at' => now()]);
            } else {
                $affected = DB::table('access_exceptions')->where('user_id', $memberId)->where('id', $recordId)
                    ->where('effect', substr($kind, 10))->whereNull('revoked_at')
                    ->update(['revoked_at' => now()->getTimestamp(), 'version' => DB::raw('version + 1'), 'updated_at' => now()]);
            }
            if ($affected !== 1) {
                $this->reject('Manual proposal is no longer active.');
            }
            DB::table('access_events')->insert([
                'user_id' => $memberId, 'source_type' => 'manual_rule', 'source_id' => $key, 'kind' => 'cancelled',
                'details' => json_encode(['record_id' => $recordId, 'fingerprint' => $fingerprint, 'proposal' => $payload], JSON_THROW_ON_ERROR),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        });
    }

    private function lockMember(int $actorId, int $memberId): User
    {
        $actor = User::query()->sharedLock()->find($actorId);
        if ($actor === null || ! AdminRole::full($actor)) {
            $this->reject('Full administrator required.');
        }
        $member = $this->coordinator->findMember($memberId);
        if ($member === null || ! DB::table('access_memberships')->where('user_id', $memberId)->where('source_type', 'legacy')->where('source_id', (string) $memberId)->exists()) {
            $this->reject('Import the member into shadow mode first.');
        }

        return $member;
    }

    private function record(int $actorId, int $memberId, int $serverId, ?array $libraries, string $kind, int $start, ?int $end, string $reason, string $key, callable $write, ?string $offer = null): int
    {
        $reason = trim($reason);
        if (! Str::isUuid($key) || $reason === '' || mb_strlen($reason) > 1000 || $start < 1 || ($end !== null && $end <= $start)) {
            $this->reject('Invalid request key, reason or validity period.');
        }
        $payload = ['actor' => $actorId, 'member' => $memberId, 'server' => $serverId, 'libraries' => $libraries,
            'kind' => $kind, 'start' => $start, 'end' => $end, 'reason' => $reason];
        if ($offer !== null) {
            $payload['offer'] = $offer;
        }
        $fingerprint = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($actorId, $memberId, $serverId, $libraries, $kind, $key, $payload, $fingerprint, $write): int {
            $member = $this->lockMember($actorId, $memberId);
            $existing = DB::table('access_events')->where('source_type', 'manual_rule')->where('source_id', $key)->first();
            if ($existing !== null) {
                $details = json_decode((string) $existing->details, true, flags: JSON_THROW_ON_ERROR);
                if ($existing->kind !== $kind || ($details['fingerprint'] ?? null) !== $fingerprint) {
                    $this->reject('Request key already used with different details.');
                }

                return (int) $details['record_id'];
            }
            if (! $member->serverAccounts()->where('media_server_id', $serverId)
                ->whereHas('mediaServer', fn ($query) => $query->where('is_enabled', true))->exists()) {
                $this->reject('Choose an enabled linked server.');
            }
            if ($libraries !== null) {
                $catalogue = Library::query()->where('media_server_id', $serverId)->pluck('external_id')->all();
                foreach ($libraries as $library) {
                    if (! in_array($library, $catalogue, true)) {
                        $this->reject('Library not found on the chosen server.');
                    }
                }
            }
            $this->coordinator->invalidate($memberId);
            $id = $write($member);
            DB::table('access_events')->insert([
                'user_id' => $memberId, 'source_type' => 'manual_rule', 'source_id' => $key, 'kind' => $kind,
                'details' => json_encode(['record_id' => $id, 'fingerprint' => $fingerprint, 'proposal' => $payload], JSON_THROW_ON_ERROR),
                'created_at' => now(), 'updated_at' => now(),
            ]);

            return $id;
        });
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['access' => $message]);
    }
}
