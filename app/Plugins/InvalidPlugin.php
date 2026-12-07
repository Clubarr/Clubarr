<?php

namespace App\Plugins;

use RuntimeException;

/** A plugin package or manifest that can't be used; $errors are sentences for the admin. */
final class InvalidPlugin extends RuntimeException
{
    /** @param list<string> $errors */
    public function __construct(public readonly array $errors)
    {
        parent::__construct(implode(' ', $errors));
    }
}
