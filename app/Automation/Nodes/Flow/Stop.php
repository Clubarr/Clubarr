<?php

namespace App\Automation\Nodes\Flow;

use App\Automation\Node;

/** Ends the run here, also on other branches. */
final class Stop extends Node
{
    public function key(): string
    {
        return 'flow.stop';
    }

    public function kind(): string
    {
        return self::FLOW;
    }

    public function label(): string
    {
        return 'Stop';
    }

    public function description(): string
    {
        return 'End the workflow here.';
    }
}
