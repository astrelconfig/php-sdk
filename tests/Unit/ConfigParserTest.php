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

        $newCheckout = $config->aspect('new-checkout');
        self::assertNotNull($newCheckout);
        self::assertSame(AspectType::Boolean, $newCheckout->type);
        self::assertFalse($newCheckout->overridden);

        $forceCheckout = $config->aspect('force-checkout');
        self::assertNotNull($forceCheckout);
        self::assertTrue($forceCheckout->overridden);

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

        self::assertTrue($config->lottery->supported);

        $flag = $config->aspect('flag');
        self::assertNotNull($flag);
        self::assertTrue($flag->default);
        self::assertFalse($flag->overridden);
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

    public function testRejectsNonBooleanOverridden(): void
    {
        $payload = Fixtures::newCheckout();
        $payload['aspects']['force-checkout']['overridden'] = 'yes';

        $this->expectException(ConfigValidationException::class);
        $this->parser->parse($payload);
    }

    public function testOverriddenDefaultsToFalseWhenAbsent(): void
    {
        $config = $this->parser->parse([
            'schema_version' => 1,
            'published_at' => '2026-06-13T00:00:00Z',
            'aspects' => [
                'flag' => ['type' => 'boolean', 'default' => false],
            ],
        ]);

        $flag = $config->aspect('flag');
        self::assertNotNull($flag);
        self::assertFalse($flag->overridden);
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
