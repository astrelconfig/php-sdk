<?php

declare(strict_types=1);

namespace Astrel\Sdk\Evaluation;

use Astrel\Sdk\Config\LotteryConfig;
use Astrel\Sdk\Config\LotterySettings;

/**
 * The deterministic lottery: a pure function of (identifier, slug, buckets).
 *
 * Algorithm `sha256_mod10000`: SHA-256 the UTF-8 seed, take the first 4 bytes
 * as a big-endian unsigned 32-bit integer, modulo 10000 to a point in
 * [0, 9999]. Buckets own half-open cumulative intervals; the bucket whose
 * running total first exceeds the point wins.
 *
 * This must be bit-identical across every Astrel SDK, so the implementation is
 * intentionally explicit and free of locale/precision surprises.
 */
final class Lottery
{
    public function __construct(
        private readonly LotterySettings $settings,
    ) {
    }

    /**
     * Compute the deterministic point in [0, 9999] for an identifier/aspect pair.
     */
    public function point(string $identifier, string $slug): int
    {
        $seed = $this->seed($identifier, $slug);
        $digest = hash('sha256', $seed, true);

        /** @var array{1: int} $unpacked */
        $unpacked = unpack('N', substr($digest, 0, 4));
        $u32 = $unpacked[1];

        // 'N' yields a non-negative value within uint32 range on 64-bit PHP.
        return $u32 % 10000;
    }

    /**
     * Select the winning bucket for a point.
     *
     * @return array{0: int, 1: mixed}|null [index, value], or null if the point
     *                                       falls outside every bucket (only
     *                                       possible for malformed weight sets)
     */
    public function select(LotteryConfig $lottery, int $point): ?array
    {
        $running = 0;
        foreach ($lottery->buckets as $index => $bucket) {
            $running += $bucket->weight;
            if ($point < $running) {
                return [$index, $bucket->value];
            }
        }

        return null;
    }

    public function seed(string $identifier, string $slug): string
    {
        return strtr($this->settings->seedFormat, [
            '{identifier}' => $identifier,
            '{aspect_slug}' => $slug,
        ]);
    }
}
