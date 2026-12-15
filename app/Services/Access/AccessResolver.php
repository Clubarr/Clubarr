<?php

namespace App\Services\Access;

/** Pure computation: no persistence, clock, notifications or media-server calls. */
final class AccessResolver
{
    /**
     * All minus selected libraries remains symbolic until a trusted catalogue is available.
     * next_at is the next potentially relevant boundary, not a promise of changed access.
     *
     * @param  list<AccessWindow>  $windows
     * @return array{all: bool, libraries: list<string>, excluded: list<string>, blocked: ?string, next_at: ?int}
     */
    public function resolve(int $serverId, array $windows, int $at, ?string $blocked = null): array
    {
        $all = false;
        $denyAll = false;
        $allowed = [];
        $denied = [];
        $next = null;
        foreach ($windows as $window) {
            if ($window->serverId !== $serverId) {
                continue;
            }
            foreach ([$window->startsAt, $window->endsAt] as $boundary) {
                if ($boundary !== null && $boundary > $at && ($next === null || $boundary < $next)) {
                    $next = $boundary;
                }
            }
            if (! $window->activeAt($at)) {
                continue;
            }
            if ($window->effect === 'deny') {
                if ($window->libraryId === null) {
                    $denyAll = true;
                } else {
                    $denied[] = $window->libraryId;
                }
            } elseif ($window->libraryId === null) {
                $all = true;
            } else {
                $allowed[] = $window->libraryId;
            }
        }

        if ($blocked !== null || $denyAll) {
            return ['all' => false, 'libraries' => [], 'excluded' => [], 'blocked' => $blocked ?? 'denied', 'next_at' => $next];
        }

        $libraries = $all ? [] : array_values(array_unique(array_diff($allowed, $denied)));
        $excluded = $all ? array_values(array_unique($denied)) : [];
        sort($libraries, SORT_STRING);
        sort($excluded, SORT_STRING);

        return ['all' => $all, 'libraries' => $libraries, 'excluded' => $excluded, 'blocked' => null, 'next_at' => $next];
    }
}
