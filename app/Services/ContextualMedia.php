<?php

namespace App\Services;

use App\Models\MediaRequest;
use App\Models\PlaySession;
use App\Models\ServerAccount;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Thin read-only aggregator for contextual media information.
 * Composes existing services and models; owns no data and writes nothing.
 */
final class ContextualMedia
{
    /**
     * Build a contextual payload for a media item.
     *
     * @param  array{title?: string, tmdb_id?: int|null, type?: string|null, media_server_id?: int|null}  $identity
     * @return array<string, mixed>
     */
    public function for(User $viewer, array $identity): array
    {
        $title = trim((string) ($identity['title'] ?? ''));
        $tmdbId = isset($identity['tmdb_id']) ? (int) $identity['tmdb_id'] : null;
        $type = $identity['type'] ?? null;

        $request = $this->findRequest($viewer, $title, $tmdbId, $type);
        $history = $this->findHistory($viewer, $title);
        $availability = $this->availability($viewer);

        return [
            'title' => $title !== '' ? $title : null,
            'tmdb_id' => $tmdbId,
            'type' => $type,
            'availability' => $availability,
            'request' => $request ? [
                'id' => $request->id,
                'status' => $request->status,
                'ready_at' => $request->ready_at?->toIso8601String(),
            ] : null,
            'history' => $history ? [
                'plays' => $history['plays'],
                'last_watched' => $history['last_watched'],
            ] : null,
            'actions' => $this->actions($request),
        ];
    }

    private function findRequest(User $viewer, string $title, ?int $tmdbId, ?string $type): ?MediaRequest
    {
        $query = MediaRequest::query()->where('user_id', $viewer->id);
        if ($tmdbId) {
            $query->where('tmdb_id', $tmdbId);
        } elseif ($title !== '') {
            $query->where('title', $title);
        } else {
            return null;
        }
        if ($type) {
            $query->where('type', $type);
        }

        return $query->latest('id')->first();
    }

    /** @return array{plays: int, last_watched: string|null}|null */
    private function findHistory(User $viewer, string $title): ?array
    {
        if ($title === '') {
            return null;
        }
        $plays = PlaySession::query()
            ->where('user_id', $viewer->id)
            ->where('title', $title)
            ->orderByDesc('started_at');

        $count = (clone $plays)->count();
        if ($count === 0) {
            return null;
        }
        $last = $plays->first();

        return [
            'plays' => $count,
            'last_watched' => $last?->started_at?->toIso8601String(),
        ];
    }

    /** @return list<array{server: string|null, status: string|null}> */
    private function availability(User $viewer): array
    {
        return ServerAccount::query()
            ->where('user_id', $viewer->id)
            ->with('mediaServer')
            ->get()
            ->map(fn (ServerAccount $account) => [
                'server' => $account->mediaServer?->name,
                'status' => $account->status?->value ?? null,
            ])
            ->values()
            ->all();
    }

    /** @return list<string> */
    private function actions(?MediaRequest $request): array
    {
        if (! $request) {
            return ['request'];
        }
        if (in_array($request->status, MediaRequest::ACTIVE, true)) {
            return ['view_request'];
        }
        if ($request->status === 'available') {
            return ['watch'];
        }

        return [];
    }
}
