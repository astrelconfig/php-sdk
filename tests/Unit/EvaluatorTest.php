<?php

declare(strict_types=1);

namespace Astrel\Sdk\Tests\Unit;

use Astrel\Sdk\Config\ConfigParser;
use Astrel\Sdk\Evaluation\Evaluator;
use Astrel\Sdk\Evaluation\ResolutionLayer;
use Astrel\Sdk\Exception\UnknownAspectException;
use Astrel\Sdk\Tests\Support\Fixtures;
use PHPUnit\Framework\TestCase;

final class EvaluatorTest extends TestCase
{
    private Evaluator $evaluator;

    protected function setUp(): void
    {
        $this->evaluator = new Evaluator();
    }

    public function testLotteryDecidesValueDeterministically(): void
    {
        $config = (new ConfigParser())->parse(Fixtures::newCheckout());

        $a = $this->evaluator->resolve($config, 'new-checkout', 'user-123');
        self::assertSame(ResolutionLayer::Lottery, $a->via);
        self::assertFalse($a->value);
        self::assertSame(0, $a->bucket);

        $b = $this->evaluator->resolve($config, 'new-checkout', 'user-789');
        self::assertSame(ResolutionLayer::Lottery, $b->via);
        self::assertTrue($b->value);
        self::assertSame(1, $b->bucket);
    }

    public function testMissingIdentifierSkipsLotteryAndReturnsDefault(): void
    {
        $config = (new ConfigParser())->parse(Fixtures::newCheckout());

        $details = $this->evaluator->resolve($config, 'new-checkout', null);

        self::assertSame(ResolutionLayer::Default, $details->via);
        self::assertFalse($details->value);
    }

    public function testOverriddenAspectWinsAndReportsOverrideLayer(): void
    {
        $config = (new ConfigParser())->parse(Fixtures::newCheckout());

        $details = $this->evaluator->resolve($config, 'force-checkout', 'user-123');

        self::assertSame(ResolutionLayer::Override, $details->via);
        self::assertTrue($details->value);
        self::assertNull($details->bucket);
    }

    public function testOverrideIsGlobalEvenWithoutIdentifier(): void
    {
        $config = (new ConfigParser())->parse(Fixtures::newCheckout());

        $details = $this->evaluator->resolve($config, 'force-checkout', null);

        self::assertSame(ResolutionLayer::Override, $details->via);
        self::assertTrue($details->value);
    }

    public function testOverrideBeatsLotteryWhenBothPresent(): void
    {
        // Defensive: backend omits lottery when overriding, but if both appear
        // the override layer must still win.
        $payload = Fixtures::newCheckout();
        $payload['aspects']['new-checkout']['overridden'] = true;
        $payload['aspects']['new-checkout']['default'] = true;
        $config = (new ConfigParser())->parse($payload);

        // user-123 would lose the lottery (false); override forces true.
        $details = $this->evaluator->resolve($config, 'new-checkout', 'user-123');

        self::assertSame(ResolutionLayer::Override, $details->via);
        self::assertTrue($details->value);
    }

    public function testDefaultWhenNoLotteryAndNoOverride(): void
    {
        $config = (new ConfigParser())->parse(Fixtures::newCheckout());

        $details = $this->evaluator->resolve($config, 'greeting', 'user-1');

        self::assertSame(ResolutionLayer::Default, $details->via);
        self::assertSame('hello', $details->value);
    }

    public function testUnsupportedAlgorithmSkipsLottery(): void
    {
        $payload = Fixtures::newCheckout();
        $payload['lottery']['algorithm'] = 'murmur_v9';
        $config = (new ConfigParser())->parse($payload);

        $details = $this->evaluator->resolve($config, 'new-checkout', 'user-789');

        self::assertSame(ResolutionLayer::Default, $details->via);
        self::assertFalse($details->value);
    }

    public function testUnknownAspectThrows(): void
    {
        $config = (new ConfigParser())->parse(Fixtures::newCheckout());

        $this->expectException(UnknownAspectException::class);
        $this->evaluator->resolve($config, 'does-not-exist', 'user-1');
    }
}
