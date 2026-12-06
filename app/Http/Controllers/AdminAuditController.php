<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\Audit;
use App\Support\AdminRole;
use App\Support\Permission;
use App\Support\StudioLayout;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The audit log: search, filters (action, area, who, period) and a CSV export of what is filtered. */
final class AdminAuditController
{
    /** At most this many lines in one export. */
    public const EXPORT_LIMIT = 50000;

    public function show(Request $request): Response
    {
        /** @var User $admin */
        $admin = $request->user();
        abort_unless(AdminRole::can($admin, Permission::AUDIT), 403);
        $filters = $this->filters($request);
        $entries = $this->query($filters)->with('actor:id,email,name')
            ->paginate(25)->withQueryString()->through(fn (AuditLog $entry) => [
                'id' => $entry->id,
                'when' => $entry->created_at->translatedFormat('j M Y, H:i:s'),
                'at' => $entry->created_at->toIso8601String(),
                'who' => $entry->actor->email ?? __('Clubarr'),
                'actorId' => $entry->actor_id,
                'action' => $entry->action,
                'details' => self::details($entry),
                'ip' => $entry->ip,
            ]);
        $layout = StudioLayout::for($admin, 'audit');
        $layout['urls'] += ['auditExport' => AdminRole::can($admin, Permission::AUDIT_EXPORT) ? route('filament.admin.studio.audit.export') : null];

        return Inertia::render('AdminAudit', $layout + [
            'entries' => $entries,
            'actions' => AuditLog::query()->distinct()->orderBy('action')->pluck('action'),
            'areas' => AuditLog::query()->distinct()->pluck('action')->map(fn (string $a) => explode('.', $a, 2)[0])->unique()->sort()->values(),
            'actors' => User::query()->whereIn('id', AuditLog::query()->whereNotNull('actor_id')->distinct()->select('actor_id'))
                ->orderBy('name')->limit(200)->get(['id', 'name', 'email'])->map(fn (User $u) => ['id' => $u->id, 'label' => $u->name.' ('.$u->email.')']),
            ...$filters,
            'total' => $entries->total(),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        abort_unless(AdminRole::can($request->user(), Permission::AUDIT_EXPORT), 403);
        $filters = $this->filters($request);
        Audit::log('audit.exported', null, array_filter(['action' => $filters['action'], 'area' => $filters['area'], 'from' => $filters['from'], 'to' => $filters['to'],
            'search' => $filters['search'] !== '' ? true : null]));
        $query = $this->query($filters)->with('actor:id,email')->limit(self::EXPORT_LIMIT);

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['id', 'time', 'who', 'action', 'subject', 'details', 'ip'], escape: '');
            foreach ($query->lazy(500) as $entry) {
                fputcsv($out, array_map([self::class, 'cell'], [
                    (string) $entry->id, $entry->created_at->toIso8601String(), $entry->actor->email ?? 'Clubarr', $entry->action,
                    $entry->subject_type === null ? '' : class_basename((string) $entry->subject_type).'#'.$entry->subject_id, self::details($entry), (string) $entry->ip,
                ]), escape: '');
            }
            fclose($out);
        }, 'audit-log-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store, private']);
    }

    /** A cell a spreadsheet will not run: =, +, -, @, tab and return at the start get a quote. */
    public static function cell(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }

    /** @return array{search: string, action: string, area: string, actor: ?int, from: ?string, to: ?string, oldest: bool} */
    private function filters(Request $request): array
    {
        $date = function (string $key) use ($request): ?string {
            $value = $request->string($key)->value();

            return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 && strtotime($value) !== false ? $value : null;
        };

        return [
            'search' => mb_substr(trim($request->string('q')->value()), 0, 120),
            'action' => mb_substr($request->string('action')->value(), 0, 120),
            'area' => mb_substr(preg_replace('/[^a-z0-9_-]/', '', $request->string('area')->value()) ?? '', 0, 40),
            'actor' => $request->integer('actor') ?: null,
            'from' => $date('from'),
            'to' => $date('to'),
            'oldest' => $request->boolean('oldest'),
        ];
    }

    /**
     * @param  array{search: string, action: string, area: string, actor: ?int, from: ?string, to: ?string, oldest: bool}  $f
     * @return Builder<AuditLog>
     */
    private function query(array $f): Builder
    {
        $like = '%'.addcslashes($f['search'], '%_\\').'%';

        return AuditLog::query()
            ->when($f['action'] !== '', fn (Builder $q) => $q->where('action', $f['action']))
            ->when($f['area'] !== '', fn (Builder $q) => $q->where('action', 'like', $f['area'].'.%'))
            ->when($f['actor'] !== null, fn (Builder $q) => $q->where('actor_id', $f['actor']))
            ->when($f['from'] !== null, fn (Builder $q) => $q->where('created_at', '>=', Carbon::parse($f['from'])->startOfDay()))
            ->when($f['to'] !== null, fn (Builder $q) => $q->where('created_at', '<=', Carbon::parse($f['to'])->endOfDay()))
            ->when($f['search'] !== '', function (Builder $q) use ($like) {
                $q->where(function (Builder $q) use ($like) {
                    $q->whereLike('action', $like)->orWhereLike('ip', $like)
                        // The details are JSON: text on PostgreSQL only after a cast, and a binary (case-sensitive) collation on MariaDB.
                        ->orWhereRaw((DB::getDriverName() === 'pgsql' ? 'LOWER(CAST(meta AS TEXT))' : 'LOWER(meta)').' LIKE ?', [mb_strtolower($like)])
                        ->orWhereHas('actor', fn (Builder $a) => $a->whereLike('email', $like)->orWhereLike('name', $like));
                });
            })
            ->orderBy('created_at', $f['oldest'] ? 'asc' : 'desc')->orderBy('id', $f['oldest'] ? 'asc' : 'desc');
    }

    private static function details(AuditLog $entry): string
    {
        return collect($entry->meta ?? [])->map(static function (mixed $value, string|int $key): string {
            return $key.': '.match (true) {
                is_array($value) => json_encode($value, JSON_INVALID_UTF8_SUBSTITUTE) ?: '',
                is_bool($value) => $value ? __('yes') : __('no'),
                default => (string) $value,
            };
        })->implode(' · ');
    }
}
