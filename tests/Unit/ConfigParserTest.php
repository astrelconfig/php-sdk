<?php

declare(strict_types=1);

namespace Astrel\Sdk\Tests\Unit;

use Astrel\Sdk\Config\AspectType;
use Astrel\Sdk\Config\ConfigParser;
use Astrel\Sdk\Exception\ConfigValidationException;
use Astrel\Sdk\Tests\Support\Fixtures;
use PHPUnit\Framework\TestCase;

final class ConfigParserTest extends TestCase
{
    private ConfigParser $parser;

    protected function setUp(): void
    {
        $this->parser = new ConfigParser();
    }

    public function testParsesValidConfig(): void
    {
        $config = $this->parser->parse(Fixtures::newCheckout());

        self::assertSame(1, $config->schemaVersion);
        self::assertTrue($config->hasAspect('new-checkout'));
        self::assertSame(AspectType::Boolean, $config->aspect('new-checkout')?->type);
        self::assertCount(1, $config->triggers);
        self::assertTrue($config->lottery->supported);
    }

    public function testParsesWithoutOptionalSections(): void
    {
        $config = $this->parser->parse([
            'schema_version' => 1,
            'published_at' => '2026-06-13T00:00:00Z',
            'aspects' => [
                'flag' => ['type' => 'boolean', 'default' => true],
            ],
        ]);

        self::assertSame([], $config->triggers);
        self::assertTrue($config->lottery->supported);
        self::assertTrue($config->aspect('flag')?->default);
    }

    public function testRejectsNewerSchemaVersion(): void
    {
        $this->expectException(ConfigValidationException::class);
        $this->parser->parse([
            'schema_version' => 2,
            'published_at' => '2026-06-13T00:00:00Z',
            'aspects' => [],
        ]);
    }

    public function testRejectsMissingRequiredField(): void
    {
        $this->expectException(ConfigValidationException::class);
        $this->parser->parse([
            'schema_version' => 1,
            'aspects' => [],
        ]);
    }

    public function testRejectsUnknownAspectType(): void
    {
        $this->expectException(ConfigValidationException::class);
        $this->parser->parse([
            'schema_version' => 1,
            'published_at' => '2026-06-13T00:00:00Z',
            'aspects' => ['x' => ['type' => 'datetime', 'default' => 'now']],
        ]);
    }

    public function testRejectsLotteryWeightsNotSummingTo10000(): void
    {
        $payload = Fixtures::newCheckout();
        $payload['aspects']['new-checkout']['lottery']['buckets'] = [
            ['value' => false, 'weight' => 4000],
            ['value' => true, 'weight' => 5000],
        ];

        $this->expectException(ConfigValidationException::class);
        $this->parser->parse($payload);
    }

    public function testRejectsSingleBucketLottery(): void
    {
        $payload = Fixtures::newCheckout();
        $payload['aspects']['new-checkout']['lottery']['buckets'] = [
            ['value' => true, 'weight' => 10000],
        ];

        $this->expectException(ConfigValidationException::class);
        $this->parser->parse($payload);
    }

    public function testRejectsInvalidTriggerSlug(): void
    {
        $payload = Fixtures::newCheckout();
        $payload['triggers'][0]['slug'] = 'Not Valid';

        $this->expectException(ConfigValidationException::class);
        $this->parser->parse($payload);
    }

    public function testUnknownAlgorithmIsToleratedButMarkedUnsupported(): void
    {
        $payload = Fixtures::newCheckout();
        $payload['lottery']['algorithm'] = 'sha512_mod10000';

        $config = $this->parser->parse($payload);

        self::assertFalse($config->lottery->supported);
    }

    public function testAcceptsFalseyDefault(): void
    {
        $config = $this->parser->parse([
            'schema_version' => 1,
            'published_at' => '2026-06-13T00:00:00Z',
            'aspects' => [
                'count' => ['type' => 'number', 'default' => 0],
            ],
        ]);

        self::assertSame(0, $config->aspect('count')?->default);
    }
}
