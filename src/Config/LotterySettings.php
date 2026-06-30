<?php

declare(strict_types=1);

namespace Astrel\Sdk\Config;

/**
 * Top-level lottery settings shared by every aspect: the hashing algorithm and
 * the seed template.
 *
 * If the published algorithm is not recognised by this SDK, {@see $supported}
 * is false and the evaluator skips the lottery layer entirely (falling through
 * to the default) rather than rejecting the whole config.
 */
final class LotterySettings
{
    public const DEFAULT_ALGORITHM = 'sha256_mod10000';
    public const DEFAULT_SEED_FORMAT = '{identifier}:{aspect_slug}';

    public function __construct(
        public readonly string $algorithm,
        public readonly string $seedFormat,
        public readonly bool $supported,
    ) {
    }

    public static function default(): self
    {
        return new self(self::DEFAULT_ALGORITHM, self::DEFAULT_SEED_FORMAT, true);
    }
}
