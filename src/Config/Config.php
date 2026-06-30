<?php

declare(strict_types=1);

namespace Astrel\Sdk\Config;

/**
 * An immutable, validated snapshot of a published Astrel configuration.
 *
 * Instances are produced by {@see ConfigParser} and swapped atomically by the
 * client; in-flight evaluations always see one whole config, never a mix.
 */
final class Config
{
    /**
     * @param list<Trigger>          $triggers ordered by priority
     * @param array<string, Aspect>  $aspects  keyed by slug
     */
    public function __construct(
        public readonly int $schemaVersion,
        public readonly string $publishedAt,
        public readonly LotterySettings $lottery,
        public readonly array $triggers,
        public readonly array $aspects,
    ) {
    }

    public function aspect(string $slug): ?Aspect
    {
        return $this->aspects[$slug] ?? null;
    }

    public function hasAspect(string $slug): bool
    {
        return isset($this->aspects[$slug]);
    }
}
