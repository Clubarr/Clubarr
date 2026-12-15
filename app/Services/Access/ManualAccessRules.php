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
    /** Null explicitly means all libraries; an empty selection is not a grant. */
    public function grantFree(int $actorId, int $memberId, int $serverId, ?array $libraries, int $start, ?int $end, string $reason, string $key): int
    {
        if ($libraries !== null) {
            if ($libraries === [] || ! array_is_list($libraries)) {
                $this->reject('Choose at least one library or explicitly choose all.');
            }
            foreach ($libraries as $library) {
                if (! is_string($library) || $library === '' || strlen($library) > 255) {
                    $this->reject('Invalid library identifier.');
                }
            }
            $libraries = array_values(array_unique($libraries));
            sort($libraries, SORT_STRING);
        }

        return $this->record($actorId, $memberId, $serverId, $libraries, 'free_grant', $start, $end, $reason, $key,
            function () use ($memberId, $serverId, $libraries, $start, $end, $key): int {
                $stamp = now();
                $id = (int) DB::table('access_memberships')->insertGetId([
                    'user_id' => $memberId, 'source_type' => 'manual', 'source_id' => $key,
                    'price_kind' => 'free', 'status' => 'active', 'starts_at' => $start, 'ends_at' => $end,
                    'created_at' => $stamp, 'updated_at' => $stamp,
                ]);
                foreach ($libraries ?? [null] as $library) {
                    DB::table('access_grants')->insert([
                        'access_membership_id' => $id, 'media_server_id' => $serverId, 'library_id' => $library,
                        'scope_key' => hash('sha256', $library === null ? 'all' : 'library:'.$library),
                        'created_at' => $stamp, 'updated_at' => $stamp,
                    ]);
                }

                return $id;
            });
    }

    public function exception(int $actorId, int $memberId, int $serverId, ?string $library, string $effect, int $start, ?int $end, string $reason, string $key): int
    {
        if (! in_array($effect, ['allow', 'deny'], true) || $library === '' || ($library !== null && strlen($library) > 255)) {
            $this->reject('Invalid exception scope.');
        }

        return $this->record($actorId, $memberId, $serverId, $library === null ? null : [$library], 'exception_'.$effect, $start, $end, $reason, $key,
            fn (): int => (int) DB::table('access_exceptions')->insertGetId([
                'user_id' => $memberId, 'media_server_id' => $serverId, 'created_by' => $actorId,
                'library_id' => $library, 'effect' => $effect, 'reason' => trim($reason),
                'starts_at' => $start, 'ends_at' => $end, 'created_at' => now(), 'updated_at' => now(),
            ]));
    }

    private function record(int $actorId, int $memberId, int $serverId, ?array $libraries, string $kind, int $start, ?int $end, string $reason, string $key, callable $write): int
    {
        $reason = trim($reason);
        if (! Str::isUuid($key) || $reason === '' || mb_strlen($reason) > 1000 || $start < 1 || ($end !== null && $end <= $start)) {
            $this->reject('Invalid request key, reason or validity period.');
        }
        $payload = ['actor' => $actorId, 'member' => $memberId, 'server' => $serverId, 'libraries' => $libraries,
            'kind' => $kind, 'start' => $start, 'end' => $end, 'reason' => $reason];
        $fingerprint = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($actorId, $memberId, $serverId, $libraries, $kind, $key, $payload, $fingerprint, $write): int {
            $actor = User::find($actorId);
            if ($actor === null || ! AdminRole::full($actor)) {
                $this->reject('Full administrator required.');
            }
            $member = User::members()->lockForUpdate()->find($memberId);
            if ($member === null || ! DB::table('access_memberships')->where('user_id', $memberId)->where('source_type', 'legacy')->exists()) {
                $this->reject('Import the member into shadow mode first.');
            }
            $existing = DB::table('access_events')->where('source_type', 'manual_rule')->where('source_id', $key)->first();
            if ($existing !== null) {
                $details = json_decode((string) $existing->details, true, flags: JSON_THROW_ON_ERROR);
                if (($details['fingerprint'] ?? null) !== $fingerprint) {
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
            $id = $write();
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
