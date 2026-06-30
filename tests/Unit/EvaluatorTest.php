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

    public function testActiveTriggerWinsOverLottery(): void
    {
        $payload = Fixtures::newCheckout();
        $payload['triggers'][0]['active'] = true;
        $config = (new ConfigParser())->parse($payload);

        // user-789 would normally win the "true" bucket via lottery anyway, so
        // use user-123 (lottery would give false) to prove the trigger wins.
        $details = $this->evaluator->resolve($config, 'new-checkout', 'user-123');

        self::assertSame(ResolutionLayer::Trigger, $details->via);
        self::assertTrue($details->value);
        self::assertSame('force-checkout', $details->triggerSlug);
    }

    public function testTriggersAreGlobalEvenWithoutIdentifier(): void
    {
        $payload = Fixtures::newCheckout();
        $payload['triggers'][0]['active'] = true;
        $config = (new ConfigParser())->parse($payload);

        $details = $this->evaluator->resolve($config, 'new-checkout', null);

        self::assertSame(ResolutionLayer::Trigger, $details->via);
        self::assertTrue($details->value);
    }

    public function testFirstActiveTriggerWins(): void
    {
        $payload = Fixtures::newCheckout();
        $payload['triggers'] = [
            ['slug' => 'first', 'active' => false, 'aspects' => ['greeting' => 'from-first']],
            ['slug' => 'second', 'active' => true, 'aspects' => ['greeting' => 'from-second']],
            ['slug' => 'third', 'active' => true, 'aspects' => ['greeting' => 'from-third']],
        ];
        $config = (new ConfigParser())->parse($payload);

        $details = $this->evaluator->resolve($config, 'greeting', null);

        self::assertSame('from-second', $details->value);
        self::assertSame('second', $details->triggerSlug);
    }

    public function testDefaultWhenNoLotteryAndNoTrigger(): void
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
