<?php

namespace App\Plugins\Sdk;

final readonly class EffectIntent
{
    public function __construct(
        public string $key,
        public string $kind,
        public string $reference,
    ) {}
}
