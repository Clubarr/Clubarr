<?php

namespace App\Security;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\Schema;

/** A sign-in lock (too many failed passwords) becomes a security event, so the Security Center shows it with the member. */
final class LoginEvents
{
    public static function fromAudit(AuditLog $entry): void
    {
        if ($entry->action !== 'auth.locked' || $entry->subject_type !== (new User)->getMorphClass() || $entry->subject_id === null) {
            return;
        }
        $user = User::query()->find($entry->subject_id);
        if ($user !== null && Schema::hasTable('security_events')) {
            app(Enforcer::class)->event($user, 'login', 'locked', null, null, __('Sign-in locked after :count failed attempts', ['count' => (int) ($entry->meta['failures'] ?? 0)]),
                ['failures' => (int) ($entry->meta['failures'] ?? 0)], now(), 20, $user->is_admin ? 'critical' : 'warning');
        }
    }
}
