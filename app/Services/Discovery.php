<?php

namespace App\Services;

use App\Integrations\Seerr;
use App\Models\MediaRequest;
use App\Models\MediaServer;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Discover on the requests page (Phase 4): what is popular and what is
 * coming, from real sources only. Popular is Seerr's trending list when
 * requests go through Seerr, otherwise what the club's members asked for in
 * the last 90 days. Choosing a title opens the existing search and request
 * flow, so availability, earlier requests and the quota are checked there.
 */
class Discovery
{
    public const CLUB_DAYS = 90;

    private const LIMIT = 12;

    public function __construct(private Requests $requests, private MemberDashboard $dashboard) {}

    /** @return array{source: string, items: list<array<string, mixed>>} */
    public function popular(User $member): array
    {
        if ($this->requests->usesSeerr()) {
            $seerr = Seerr::fromSettings();
            $items = Cache::get('clubarr:discover:trending');
            if (! is_array($items)) {
                try {
                    $items = $seerr === null ? [] : $seerr->trending();
                    foreach (array_slice($items, 0, self::LIMIT) as $item) {
                        app(RequestArtwork::class)->primeSeerr($item);
                    }
                    Cache::put('clubarr:discover:trending', $items, 1800);
                } catch (Throwable $e) {
                    // Remember the failure for a minute: the next page loads don't each wait for Seerr's timeout.
                    report($e);
                    $items = [];
                    Cache::put('clubarr:discover:trending', $items, 60);
                }
            }
            if ($items !== []) {
                return ['source' => 'seerr', 'items' => array_map(fn (array $item) => [
                    'type' => $item['type'], 'tmdb' => $item['tmdb'], 'idKind' => 'tmdb', 'title' => $item['title'], 'year' => $item['year'],
                    'poster' => $item['poster'] !== null ? route('filament.app.tmdb', ['file' => ltrim($item['poster'], '/')]) : null,
                    'state' => $item['state'],
                ], array_slice($items, 0, self::LIMIT))];
            }
        }

        return ['source' => 'club', 'items' => $this->club()];
    }

    /** @return list<array{title: string, detail: string, date: string, poster: ?string}> */
    public function upcoming(User $member): array
    {
        return $this->dashboard->upcoming($member);
    }

    /** @return list<array{type: string, tmdb: int, idKind: string, title: string, year: ?int, poster: ?string, members: int}> */
    private function club(): array
    {
        // Project the catalogue identity before grouping. MariaDB's ONLY_FULL_GROUP_BY
        // does not reliably recognize equivalent expressions in SELECT and GROUP BY.
        $requests = MediaRequest::query()
            ->where('created_at', '>=', now()->subDays(self::CLUB_DAYS))
            // What the club wants: a request the admin declined, or the member cancelled, says nothing about that.
            // Requests through Seerr are saved without a status.
            ->where(fn ($query) => $query->whereNull('status')->orWhereNotIn('status', ['declined', 'cancelled']))
            // A TVDB series and a TMDB series with the same number are different titles. Movies share TMDB.
            ->select('type', 'title', 'user_id', 'arr_title_id', DB::raw('COALESCE(arr_title_id, tmdb_id) as title_id'), DB::raw("CASE WHEN type = 'tv' AND arr_title_id IS NOT NULL THEN 'tvdb' ELSE 'tmdb' END as id_kind"), DB::raw('CASE WHEN arr_title_id IS NOT NULL THEN media_server_id ELSE NULL END as source_server_id'));

        return Cache::remember('clubarr:discover:club:v3', 900, fn () => DB::query()->fromSub($requests->toBase(), 'catalogue_requests')
            ->select('type', 'title_id', 'id_kind', DB::raw('MAX(title) as title'), DB::raw('COUNT(DISTINCT user_id) as members'), DB::raw('MAX(source_server_id) as source_server_id'), DB::raw('MAX(arr_title_id) as direct_id'))
            ->groupBy('type', 'title_id', 'id_kind')
            ->orderByDesc('members')->orderBy('title')
            ->limit(self::LIMIT)->get()
            ->map(function (object $row): array {
                $server = $row->source_server_id === null ? null : MediaServer::find($row->source_server_id);
                $art = app(RequestArtwork::class)->get((string) $row->type, (int) $row->title_id, $server, $row->direct_id !== null);

                return [
                    'type' => (string) $row->type, 'tmdb' => (int) $row->title_id, 'idKind' => (string) $row->id_kind, 'title' => (string) $row->title,
                    'year' => $art['year'], 'poster' => $art['poster'], 'members' => (int) $row->members,
                ];
            })->all());
    }
}
