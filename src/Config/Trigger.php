<?php

declare(strict_types=1);

namespace Astrel\Sdk\Config;

/**
 * A global override. When active, it overrides any aspect it names for every
 * caller, independent of identifier. Triggers are evaluated in array order and
 * the first active trigger that names the aspect wins.
 */
final class Trigger
{
    /**
     * @param array<string, mixed> $aspects override value keyed by aspect slug
     */
    public function __construct(
        public readonly string $slug,
        public readonly bool $active,
        public readonly array $aspects,
    ) {
    }

    public function overrides(string $slug): bool
    {
        return $this->active && array_key_exists($slug, $this->aspects);
    }
}
