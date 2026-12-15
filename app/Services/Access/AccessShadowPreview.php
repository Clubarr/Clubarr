<?php

namespace App\Services\Access;

use App\Enums\ServerType;
use App\Models\ServerAccount;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class AccessShadowPreview
{
    public function __construct(private LegacyAccessShadow $shadow) {}

    /** Full admins can see the import entry point without writing or calling drivers. */
    public function forMember(User $member): ?array
    {
        if ($member->is_admin) {
            return null;
        }
        if (! DB::table('access_memberships')->where('user_id', $member->id)
            ->where('source_type', 'legacy')->where('source_id', (string) $member->id)->exists()) {
            return ['imported' => false, 'importUrl' => route('filament.admin.studio.members.access-proposals.import', $member)];
        }

        $result = $this->shadow->compare($member->id);
        $result['imported'] = true;
        $accounts = $member->loadMissing('serverAccounts.mediaServer.libraries')->serverAccounts->keyBy('media_server_id');
        foreach ($result['accounts'] as &$row) {
            $server = $accounts->get($row['server_id'])?->mediaServer;
            $names = $server?->libraries->pluck('name', 'external_id')->all() ?? [];
            $label = static fn (string $id): string => isset($names[$id]) && $names[$id] !== $id ? $names[$id].' ('.$id.')' : $id;
            $row['name'] = $server->name ?? (string) $row['server_id'];
            foreach (['legacy', 'resolved'] as $side) {
                foreach (['libraries', 'excluded'] as $field) {
                    $row[$side][$field] = array_map($label, $row[$side][$field]);
                }
            }
        }
        unset($row);

        $result['targets'] = $accounts->filter(fn (ServerAccount $account) => $account->mediaServer->is_enabled)
            ->map(fn (ServerAccount $account) => [
                'id' => $account->media_server_id,
                'name' => $account->mediaServer->name,
                'libraries' => $account->mediaServer->libraries->map(fn ($library) => [
                    'id' => $library->external_id, 'name' => $library->name,
                ])->values()->all(),
            ])->values()->all();
        $state = DB::table('access_member_states')->where('user_id', $member->id)->first();
        $result['liveVersion'] = $state !== null && $state->authority === 'engine' ? (int) $state->version : null;
        $result['engineEnabled'] = config('clubarr.access_engine') === true;
        $review = app(AccessReconciliationPreview::class)->forMember($member->id);
        $result['reviewRevision'] = $review['revision'];
        $matchingAccounts = $review['accounts'] !== [];
        foreach ($review['accounts'] as $row) {
            if ($row['plan']['action'] !== 'none' || ! $row['comparison']['matches']) {
                $matchingAccounts = false;

                break;
            }
        }
        $result['canCheckpoint'] = $result['liveVersion'] === null && $review['blockers'] === [] && $matchingAccounts;
        $result['checkpointReady'] = $result['canCheckpoint'] && $state !== null && $state->authority === 'legacy'
            && hash_equals((string) $state->revision, $review['revision']);
        $result['pinTargets'] = $accounts->map(fn (ServerAccount $account) => [
            'id' => $account->media_server_id,
            'name' => $account->mediaServer->name,
            'supported' => in_array($account->mediaServer->type, [ServerType::Jellyfin, ServerType::Emby], true) && $account->mediaServer->is_enabled,
        ])->values()->all();
        $supportedTargets = $result['pinTargets'] !== [];
        foreach ($result['pinTargets'] as $target) {
            if (! $target['supported']) {
                $supportedTargets = false;

                break;
            }
        }
        $result['canActivate'] = $result['engineEnabled'] && $result['checkpointReady'] && $supportedTargets
            && ! $member->extraUsers()->exists();
        $result['checkpointUrl'] = route('filament.admin.studio.members.access-proposals.checkpoint', $member);
        $result['activationUrl'] = route('filament.admin.studio.members.access-proposals.activate', $member);
        $result['rules'] = $this->rules($member);
        $result['createUrl'] = route('filament.admin.studio.members.access-proposals', $member);
        $result['renewUrl'] = route('filament.admin.studio.members.access-proposals.renewal', $member);
        $result['cancelUrl'] = route('filament.admin.studio.members.access-proposals.cancel', $member);
        $result['requestKey'] = (string) Str::uuid();
        $result['now'] = now()->getTimestamp();

        return $result;
    }

    /** Present the recorded proposals and cancellations; no arbitrary event metadata is exposed. */
    private function rules(User $member): array
    {
        $rows = [];
        $cancelled = [];
        $memberships = DB::table('access_memberships')->where('user_id', $member->id)->whereIn('source_type', ['manual', 'trial'])->get()->keyBy('id');
        $events = DB::table('access_events')->where('user_id', $member->id)->where('source_type', 'manual_rule')->orderBy('id')->get();
        foreach ($events as $event) {
            $details = json_decode((string) $event->details, true, flags: JSON_THROW_ON_ERROR);
            $proposal = $details['proposal'];
            $id = (int) $details['record_id'];
            if ($event->kind === 'cancelled') {
                $cancelled[$proposal['kind'].':'.$id] = true;

                continue;
            }
            $membership = $event->kind === 'free_grant' ? $memberships->get($id) : null;
            $rows[] = [
                'id' => $id,
                'kind' => $event->kind,
                'server' => $proposal['server'],
                'libraries' => $proposal['libraries'],
                'start' => $membership !== null ? (int) $membership->starts_at : $proposal['start'],
                'end' => $membership !== null ? ($membership->ends_at === null ? null : (int) $membership->ends_at) : $proposal['end'],
                'isTrial' => $membership !== null && (bool) $membership->is_trial,
                'offer' => $proposal['offer'] ?? null,
                'version' => $membership !== null ? (int) $membership->version : null,
                'autoRenew' => $membership !== null && (bool) $membership->auto_renew,
                'canRenew' => $membership !== null && $membership->source_type === 'manual' && $membership->price_kind === 'free' && $membership->status === 'active' && ! $membership->is_trial && $membership->starts_at !== null && $membership->ends_at !== null && (int) $membership->ends_at > (int) $membership->starts_at,
                'reason' => $proposal['reason'],
                'actor' => $proposal['actor'],
                'cancelKey' => (string) Str::uuid(),
            ];
        }
        foreach ($rows as &$row) {
            $row['cancelled'] = isset($cancelled[$row['kind'].':'.$row['id']]);
        }
        unset($row);

        return array_reverse($rows);
    }
}
