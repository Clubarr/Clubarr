<?php

namespace App\Services\Access;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class AccessShadowPreview
{
    public function __construct(private LegacyAccessShadow $shadow) {}

    /** Only explicitly imported members have a preview. No writes or driver calls. */
    public function forMember(User $member): ?array
    {
        if ($member->is_admin || ! DB::table('access_memberships')->where('user_id', $member->id)
            ->where('source_type', 'legacy')->where('source_id', (string) $member->id)->exists()) {
            return null;
        }

        $result = $this->shadow->compare($member->id);
        $accounts = $member->loadMissing('serverAccounts.mediaServer.libraries')->serverAccounts->keyBy('media_server_id');
        foreach ($result['accounts'] as &$row) {
            $server = $accounts->get($row['server_id'])?->mediaServer;
            $names = $server?->libraries->pluck('name', 'external_id')->all() ?? [];
            $label = static fn (string $id): string => isset($names[$id]) && $names[$id] !== $id ? $names[$id].' ('.$id.')' : $id;
            $row['name'] = $server?->name ?? (string) $row['server_id'];
            foreach (['legacy', 'resolved'] as $side) {
                foreach (['libraries', 'excluded'] as $field) {
                    $row[$side][$field] = array_map($label, $row[$side][$field]);
                }
            }
        }
        unset($row);

        return $result;
    }
}
