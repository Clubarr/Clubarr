<?php

namespace App\Plugins\Sdk;

use RuntimeException;

/**
 * Declarative, read-only connection probe for a trusted extension.
 * Credentials are resolved from the owning plugin's encrypted configuration.
 */
final readonly class IntegrationAdapter
{
    /** @param list<string> $capabilities */
    public function __construct(
        public string $key,
        public string $label,
        public string $urlField,
        public string $secretField,
        public string $probePath,
        public string $auth = 'bearer',
        public array $capabilities = [],
    ) {
        if (! preg_match('/^[a-z][a-z0-9-]{0,40}$/D', $key) || trim($label) === '' || mb_strlen($label) > 80
            || ! preg_match('/^[a-z][a-z0-9_]{0,40}$/D', $urlField) || ! preg_match('/^[a-z][a-z0-9_]{0,40}$/D', $secretField)
            || $urlField === $secretField || ! in_array($auth, ['bearer', 'api_key'], true)) {
            throw new RuntimeException('Invalid integration adapter descriptor.');
        }
        if (! preg_match('#^/(?:[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)*/?)?$#D', $probePath) || strlen($probePath) > 200) {
            throw new RuntimeException('Integration probe must use a fixed relative read-only path.');
        }
        if (count($capabilities) > 24) {
            throw new RuntimeException('Too many integration capabilities.');
        }
        foreach ($capabilities as $capability) {
            if (! self::validCapability($capability)) {
                throw new RuntimeException('Invalid integration capability identifier.');
            }
        }
    }

    /** Keep runtime validation for arrays supplied by external PHP plugins. */
    private static function validCapability(mixed $capability): bool
    {
        return is_string($capability) && preg_match('/^[a-z][a-z0-9_]{0,40}$/D', $capability) === 1;
    }
}
