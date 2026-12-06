<?php

namespace App\Services\Jobs;

use App\Logging\RedactSecrets;
use Throwable;

/**
 * What admins see of a job's error: the exception's short class and the
 * first line of its message, without tokens, passwords, keys, email
 * addresses or file paths, at most 300 characters. Never a stack trace.
 */
final class JobErrors
{
    public static function summary(Throwable $e): string
    {
        return self::clean(class_basename($e).': '.$e->getMessage());
    }

    /** From failed_jobs.exception (the whole text Laravel stores). */
    public static function fromStored(string $stored): string
    {
        $first = strtok(trim($stored), "\n") ?: '';
        // "Some\Namespace\SomeException: message in /path/file.php:12"
        $first = (string) preg_replace('/^([A-Za-z0-9_\\\\]+\\\\)?([A-Za-z0-9_]+)(:|$)/', '$2$3', $first);

        return self::clean($first);
    }

    public static function clean(string $text): string
    {
        $text = (string) strtok($text, "\n");
        $text = RedactSecrets::text($text);
        $text = (string) preg_replace('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', '[email]', $text);
        $text = (string) preg_replace('#\s+in\s+/[^\s]+:\d+$#', '', $text);
        $text = (string) preg_replace('#(?<![a-z]:)/(?:[\w.-]+/)+[\w.-]+\.php(?::\d+)?#i', '[file]', $text);

        return mb_substr(trim($text), 0, 300);
    }

    /** "App\Jobs\SendNewsletter" → "SendNewsletter"; notifications keep their own name. */
    public static function shortName(string $name): string
    {
        return class_basename($name) ?: $name;
    }
}
