<?php

namespace App\Services\Access;

use App\Models\User;
use DateTimeInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

/** Shared local proposal coordination. Does not grant live access or change authority. */
final class AccessCoordinator
{
    public function findMember(int $memberId): ?User
    {
        $this->requireTransaction();

        return User::members()->lockForUpdate()->find($memberId);
    }

    public function requireMember(int $memberId): User
    {
        return $this->findMember($memberId) ?? throw (new ModelNotFoundException)->setModel(User::class, [$memberId]);
    }

    /** Caller holds the member lock; null is explicit all, [] is no grant. */
    public function appendGrants(User $member, int $membershipId, int $serverId, ?array $libraries, DateTimeInterface $stamp): void
    {
        $this->requireTransaction();

        if ($libraries !== null) {
            if (! array_is_list($libraries)) {
                throw new InvalidArgumentException('Invalid library scope.');
            }
            foreach ($libraries as $library) {
                if (! is_string($library) || trim($library) === '' || strlen($library) > 255) {
                    throw new InvalidArgumentException('Invalid library identifier.');
                }
            }
            $libraries = array_values(array_unique($libraries));
            sort($libraries, SORT_STRING);
        }

        if (! DB::table('access_memberships')->where('id', $membershipId)->where('user_id', $member->id)->exists()
            || ! $member->serverAccounts()->where('media_server_id', $serverId)->exists()) {
            throw new InvalidArgumentException('Membership or server does not belong to this member.');
        }

        foreach ($libraries ?? [null] as $library) {
            DB::table('access_grants')->insert([
                'access_membership_id' => $membershipId,
                'media_server_id' => $serverId,
                'library_id' => $library,
                'scope_key' => hash('sha256', $library === null ? 'all' : 'library:'.$library),
                'created_at' => $stamp,
                'updated_at' => $stamp,
            ]);
        }
    }

    private function requireTransaction(): void
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('Access coordination requires a database transaction.');
        }
    }
}
