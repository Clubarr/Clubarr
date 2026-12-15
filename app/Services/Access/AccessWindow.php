<?php

namespace App\Services\Access;

use InvalidArgumentException;

/** One server-scoped grant or personal exception. Null library means explicitly all. */
final readonly class AccessWindow
{
    public function __construct(
        public int $serverId,
        public ?string $libraryId,
        public string $effect,
        public ?int $startsAt,
        public ?int $endsAt,
    ) {
        if ($serverId < 1 || $libraryId === '' || ! in_array($effect, ['allow', 'deny'], true)
            || ($startsAt !== null && $endsAt !== null && $startsAt >= $endsAt)) {
            throw new InvalidArgumentException('Invalid access window.');
        }
    }

    public function activeAt(int $at): bool
    {
        return ($this->startsAt === null || $this->startsAt <= $at)
            && ($this->endsAt === null || $at < $this->endsAt);
    }
}
