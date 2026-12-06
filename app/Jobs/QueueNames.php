<?php

namespace App\Jobs;

/**
 * The queues Clubarr's jobs go on. In the container two workers run
 * (docker/supervisord.conf): one for critical then default work, one for
 * bulk sends, so a message to every member never holds up a password link
 * or an alert. A source install runs the same, or one worker with
 * --queue=critical,default,bulk.
 */
final class QueueNames
{
    /** What a person is waiting for right now: password links, admin alerts. */
    public const CRITICAL = 'critical';

    /** Everything else, as before. */
    public const DEFAULT = 'default';

    /** Long sends to many members: messages and newsletters. */
    public const BULK = 'bulk';

    /** @return list<string> every queue, in the order one worker should take them */
    public static function all(): array
    {
        return [self::CRITICAL, self::DEFAULT, self::BULK];
    }
}
