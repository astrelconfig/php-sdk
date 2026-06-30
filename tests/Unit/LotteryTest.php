<?php

declare(strict_types=1);

namespace Astrel\Sdk\Tests\Unit;

use Astrel\Sdk\Config\Bucket;
use Astrel\Sdk\Config\LotteryConfig;
use Astrel\Sdk\Config\LotterySettings;
use Astrel\Sdk\Evaluation\Lottery;
use PHPUnit\Framework\TestCase;

final class LotteryTest extends TestCase
{
    private function lottery(): Lottery
    {
        return new Lottery(LotterySettings::default());
    }

    /**
     * Golden vectors from the Astrel SDK guide. These MUST match byte-for-byte
     * across every SDK; if this test fails the lottery is non-conformant.
     */
    public function testGoldenVectorPoints(): void
    {
        $lottery = $this->lottery();

        self::assertSame(1515, $lottery->point('user-123', 'new-checkout'));
        self::assertSame(7064, $lottery->point('user-789', 'new-checkout'));
    }

    public function testSeedFormat(): void
    {
        self::assertSame('user-123:new-checkout', $this->lottery()->seed('user-123', 'new-checkout'));
    }

    public function testPointIsWithinRange(): void
    {
        $lottery = $this->lottery();
        for ($i = 0; $i < 1000; $i++) {
            $point = $lottery->point('user-' . $i, 'aspect');
            self::assertGreaterThanOrEqual(0, $point);
            self::assertLessThan(10000, $point);
        }
    }

    public function testGoldenVectorTwoWaySelection(): void
    {
        $lottery = $this->lottery();
        $buckets = new LotteryConfig([
            new Bucket('a', 5000),
            new Bucket('b', 5000),
        ]);

        // user-123 -> 1515 -> bucket a; user-789 -> 7064 -> bucket b
        self::assertSame([0, 'a'], $lottery->select($buckets, 1515));
        self::assertSame([1, 'b'], $lottery->select($buckets, 7064));
    }

    public function testGoldenVectorThreeWaySelection(): void
    {
        $lottery = $this->lottery();
        $buckets = new LotteryConfig([
            new Bucket('a', 3334),
            new Bucket('b', 3333),
            new Bucket('c', 3333),
        ]);

        self::assertSame([0, 'a'], $lottery->select($buckets, 1515));
        self::assertSame([2, 'c'], $lottery->select($buckets, 7064));
    }

    /**
     * Half-open intervals: bucket a owns [0, 5000), bucket b owns [5000, 10000).
     */
    public function testBucketBoundaries(): void
    {
        $lottery = $this->lottery();
        $buckets = new LotteryConfig([
            new Bucket('a', 5000),
            new Bucket('b', 5000),
        ]);

        self::assertSame([0, 'a'], $lottery->select($buckets, 0));
        self::assertSame([0, 'a'], $lottery->select($buckets, 4999));
        self::assertSame([1, 'b'], $lottery->select($buckets, 5000));
        self::assertSame([1, 'b'], $lottery->select($buckets, 9999));
    }

    public function testSelectReturnsNullWhenWeightsUnderfill(): void
    {
        $lottery = $this->lottery();
        $buckets = new LotteryConfig([
            new Bucket('a', 100),
            new Bucket('b', 100),
        ]);

        self::assertNull($lottery->select($buckets, 9999));
    }
}
