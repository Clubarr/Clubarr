<?php

namespace App\Automation;

use RuntimeException;

/**
 * An action could not be done. $retry says whether trying again later can
 * help (a server that did not answer) or not (the member has no account).
 */
class ActionFailed extends RuntimeException
{
    public function __construct(string $message, public readonly bool $retry = true)
    {
        parent::__construct($message);
    }

    public static function permanent(string $message): self
    {
        return new self($message, false);
    }
}
