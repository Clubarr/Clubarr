<?php

namespace App\Services\Access;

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
        $result['liveVersion'] = DB::table('access_member_states')->where('user_id', $member->id)->where('authority', 'engine')->value('version');
        $result['rules'] = $this->rules($member);
        $result['createUrl'] = route('filament.admin.studio.members.access-proposals', $member);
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
        $events = DB::table('access_events')->where('user_id', $member->id)->where('source_type', 'manual_rule')->orderBy('id')->get();
        foreach ($events as $event) {
            $details = json_decode((string) $event->details, true, flags: JSON_THROW_ON_ERROR);
            $proposal = $details['proposal'];
            $id = (int) $details['record_id'];
            if ($event->kind === 'cancelled') {
                $cancelled[$proposal['kind'].':'.$id] = true;

                continue;
            }
            $rows[] = [
                'id' => $id,
                'kind' => $event->kind,
                'server' => $proposal['server'],
                'libraries' => $proposal['libraries'],
                'start' => $proposal['start'],
                'end' => $proposal['end'],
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
