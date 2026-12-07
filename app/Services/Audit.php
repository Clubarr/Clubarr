<?php

namespace App\Services;

use App\Automation\EventBus;
use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Throwable;

/** Writes the audit log. Never throws: a failed log line must not stop the action. */
class Audit
{
    /** @param array<string, mixed> $meta never secrets */
    public static function log(string $action, ?Model $subject = null, array $meta = [], ?int $actorId = null): void
    {
        try {
            $entry = AuditLog::create([
                'actor_id' => $actorId ?? Auth::id(),
                'action' => $action,
                'subject_type' => $subject?->getMorphClass(),
                'subject_id' => $subject?->getKey(),
                'ip' => app()->runningInConsole() ? null : request()->ip(),
                'meta' => $meta ?: null,
            ]);
            AdminAlerts::fromAudit($action, $subject, $meta, $actorId ?? Auth::id());
        } catch (Throwable $e) {
            report($e);

            return;
        }
        // Workflows that start on this event (Phase 5); a failure here never stops the action either.
        try {
            app(EventBus::class)->record($entry);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
