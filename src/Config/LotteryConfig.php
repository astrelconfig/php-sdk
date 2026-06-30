<?php

declare(strict_types=1);

namespace Astrel\Sdk\Config;

/**
 * Per-aspect lottery definition: an ordered set of weighted buckets.
 */
final class LotteryConfig
{
    /**
     * @param list<Bucket> $buckets ordered; cumulative weights map to the
     *                              half-open point intervals [0, 10000)
     */
    public function __construct(
        public readonly array $buckets,
    ) {
    }
}
