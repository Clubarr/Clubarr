<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use App\Support\AdminRole;
use App\Support\StudioLayout;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class AdminAuditController
{
    public function show(Request $request): Response
    {
        /** @var User $admin */
        $admin = $request->user();
        abort_unless(AdminRole::full($admin), 403);
        $search = mb_substr(trim($request->string('q')->value()), 0, 120);
        $action = mb_substr($request->string('action')->value(), 0, 120);
        $oldest = $request->boolean('oldest');
        $entries = AuditLog::query()->with('actor:id,email')
            ->when($action !== '', fn (Builder $query) => $query->where('action', $action))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('action', 'like', '%'.$search.'%')
                        ->orWhereHas('actor', fn (Builder $actor) => $actor->where('email', 'like', '%'.$search.'%'));
                });
            })
            ->orderBy('created_at', $oldest ? 'asc' : 'desc')->orderBy('id', $oldest ? 'asc' : 'desc')
            ->paginate(25)->withQueryString()->through(static fn (AuditLog $entry) => [
                'id' => $entry->id,
                'when' => $entry->created_at->translatedFormat('j M Y, H:i:s'),
                'who' => $entry->actor->email ?? __('Clubarr'),
                'action' => $entry->action,
                'details' => collect($entry->meta ?? [])->map(static function (mixed $value, string $key): string {
                    return $key.': '.match (true) {
                        is_array($value) => json_encode($value, JSON_INVALID_UTF8_SUBSTITUTE) ?: '',
                        is_bool($value) => $value ? __('yes') : __('no'),
                        default => (string) $value,
                    };
                })->implode(' · '),
                'ip' => $entry->ip,
            ]);

        return Inertia::render('AdminAudit', StudioLayout::for($admin, 'audit') + [
            'entries' => $entries,
            'actions' => AuditLog::query()->distinct()->orderBy('action')->pluck('action'),
            'search' => $search,
            'action' => $action,
            'oldest' => $oldest,
        ]);
    }
}
