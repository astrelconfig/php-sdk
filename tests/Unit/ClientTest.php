<?php

declare(strict_types=1);

namespace Astrel\Sdk\Tests\Unit;

use Astrel\Sdk\Client;
use Astrel\Sdk\Clock\FrozenClock;
use Astrel\Sdk\Evaluation\ResolutionLayer;
use Astrel\Sdk\Options;
use Astrel\Sdk\Storage\InMemoryConfigStore;
use Astrel\Sdk\Storage\StoredConfig;
use Astrel\Sdk\Telemetry\CallbackTelemetrySink;
use Astrel\Sdk\Telemetry\ExposureEvent;
use Astrel\Sdk\Tests\Support\Fixtures;
use Astrel\Sdk\Tests\Support\QueueHttpClient;
use Astrel\Sdk\Tests\Support\TransportError;
use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class ClientTest extends TestCase
{
    private QueueHttpClient $http;
    private FrozenClock $clock;

    protected function setUp(): void
    {
        $this->http = new QueueHttpClient();
        $this->clock = new FrozenClock(1_000);
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function options(array $overrides = []): Options
    {
        return new Options(
            endpoint: 'https://cdn.astrel.io/acme/proj123/development.json',
            pollInterval: $overrides['pollInterval'] ?? 60,
            pollJitter: $overrides['pollJitter'] ?? 0.0,
            fetchOnInit: $overrides['fetchOnInit'] ?? true,
            clock: $this->clock,
            store: $overrides['store'] ?? new InMemoryConfigStore(),
            telemetry: $overrides['telemetry'] ?? new \Astrel\Sdk\Telemetry\NullTelemetrySink(),
            httpClient: $this->http,
            requestFactory: new HttpFactory(),
            telemetryEnabled: $overrides['telemetryEnabled'] ?? true,
        );
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function jsonResponse(array $payload, int $status = 200, ?string $etag = null): Response
    {
        $headers = ['Content-Type' => 'application/json'];
        if ($etag !== null) {
            $headers['ETag'] = $etag;
        }

        return new Response($status, $headers, json_encode($payload, JSON_THROW_ON_ERROR));
    }

    public function testFetchesOnInitAndEvaluates(): void
    {
        $this->http->push($this->jsonResponse(Fixtures::newCheckout(), 200, '"v1"'));

        $client = new Client($this->options());

        self::assertTrue($client->isReady());
        self::assertFalse($client->getBoolean('new-checkout', 'user-123'));
        self::assertTrue($client->getBoolean('new-checkout', 'user-789'));
        self::assertSame('hello', $client->getString('greeting', 'user-1'));
        self::assertSame(10, $client->getNumber('max-items'));
        self::assertSame(['color' => 'blue', 'dense' => false], $client->getJson('theme'));
    }

    public function testReturnsFallbackWhenNotReady(): void
    {
        $this->http->push(new TransportError('offline'));

        $client = new Client($this->options());

        self::assertFalse($client->isReady());
        self::assertTrue($client->getBoolean('new-checkout', 'user-1', fallback: true));
        self::assertSame('x', $client->getString('greeting', fallback: 'x'));
    }

    public function testReturnsFallbackForUnknownSlug(): void
    {
        $this->http->push($this->jsonResponse(Fixtures::newCheckout()));
        $client = new Client($this->options());

        self::assertSame('nope', $client->getString('missing', 'user-1', 'nope'));
    }

    public function testReturnsFallbackOnTypeMismatch(): void
    {
        $this->http->push($this->jsonResponse(Fixtures::newCheckout()));
        $client = new Client($this->options());

        // "greeting" is a string aspect; asking for a boolean must fall back.
        self::assertTrue($client->getBoolean('greeting', 'user-1', fallback: true));
        self::assertSame(42, $client->getNumber('greeting', 'user-1', 42));
    }

    public function testNotModifiedKeepsConfigAndSendsIfNoneMatch(): void
    {
        $this->http->push($this->jsonResponse(Fixtures::newCheckout(), 200, '"v1"'));
        $client = new Client($this->options(['fetchOnInit' => true]));

        $this->http->push(new Response(304));
        self::assertTrue($client->refresh());

        $lastRequest = $this->http->lastRequest();
        self::assertNotNull($lastRequest);
        self::assertSame('"v1"', $lastRequest->getHeaderLine('If-None-Match'));
        self::assertTrue($client->isReady());
        self::assertSame('hello', $client->getString('greeting'));
    }

    public function testFetchesAnonymouslyWithoutAuthHeader(): void
    {
        $this->http->push($this->jsonResponse(Fixtures::newCheckout()));
        new Client($this->options());

        $request = $this->http->lastRequest();
        self::assertNotNull($request);
        self::assertFalse($request->hasHeader('Authorization'));
    }

    public function testTransportFailureKeepsLastKnownGood(): void
    {
        $this->http->push($this->jsonResponse(Fixtures::newCheckout()));
        $client = new Client($this->options());
        self::assertTrue($client->isReady());

        // Advance past any backoff window, then fail.
        $this->clock->advance(10);
        $this->http->push(new TransportError('boom'));
        self::assertFalse($client->refresh());

        // Still serving the previous good config.
        self::assertSame('hello', $client->getString('greeting'));
    }

    public function testInvalidPayloadIsRejectedAndKeepsLastKnownGood(): void
    {
        $this->http->push($this->jsonResponse(Fixtures::newCheckout()));
        $client = new Client($this->options());

        $this->clock->advance(10);
        $this->http->push($this->jsonResponse(['schema_version' => 99, 'published_at' => 'x', 'aspects' => []]));
        self::assertFalse($client->refresh());

        self::assertSame('hello', $client->getString('greeting'));
    }

    public function testBacksOffAfterFailure(): void
    {
        // No fetch on init; drive refresh manually.
        $this->http->push(new TransportError('boom'));
        $client = new Client($this->options(['fetchOnInit' => false]));

        self::assertFalse($client->refresh()); // consumes the error, sets backoff

        // Immediately retrying is skipped (still inside backoff window): no new
        // request is sent, so the queue is untouched and refresh returns false.
        $requestsBefore = count($this->http->requests);
        self::assertFalse($client->refresh());
        self::assertCount($requestsBefore, $this->http->requests);
    }

    public function testBootstrapsFromStoreWithoutNetwork(): void
    {
        $store = new InMemoryConfigStore(new StoredConfig(Fixtures::newCheckout(), '"v1"', 900));

        $client = new Client($this->options(['fetchOnInit' => false, 'store' => $store]));

        self::assertTrue($client->isReady());
        self::assertSame('hello', $client->getString('greeting'));
    }

    public function testSuccessfulFetchPersistsToStore(): void
    {
        $store = new InMemoryConfigStore();
        $this->http->push($this->jsonResponse(Fixtures::newCheckout(), 200, '"v9"'));

        new Client($this->options(['store' => $store]));

        $stored = $store->load();
        self::assertNotNull($stored);
        self::assertSame('"v9"', $stored->etag);
    }

    public function testEmitsExposureTelemetry(): void
    {
        /** @var list<ExposureEvent> $events */
        $events = [];
        $sink = new CallbackTelemetrySink(function (ExposureEvent $e) use (&$events): void {
            $events[] = $e;
        });

        $this->http->push($this->jsonResponse(Fixtures::newCheckout()));
        $client = new Client($this->options(['telemetry' => $sink]));

        $client->getBoolean('new-checkout', 'user-789');

        self::assertCount(1, $events);
        self::assertSame('new-checkout', $events[0]->aspect);
        self::assertTrue($events[0]->value);
        self::assertSame(ResolutionLayer::Lottery, $events[0]->via);
        self::assertSame('user-789', $events[0]->identifier);
        self::assertSame(1, $events[0]->bucketIndex);
    }

    public function testTelemetryCanBeDisabled(): void
    {
        $events = [];
        $sink = new CallbackTelemetrySink(function (ExposureEvent $e) use (&$events): void {
            $events[] = $e;
        });

        $this->http->push($this->jsonResponse(Fixtures::newCheckout()));
        $client = new Client($this->options(['telemetry' => $sink, 'telemetryEnabled' => false]));

        $client->getBoolean('new-checkout', 'user-789');

        self::assertSame([], $events);
    }

    public function testOverriddenAspectResolvesViaOverride(): void
    {
        $this->http->push($this->jsonResponse(Fixtures::newCheckout()));
        $client = new Client($this->options());

        // "force-checkout" is backend-pinned to true via the override layer.
        self::assertTrue($client->getBoolean('force-checkout', 'user-123'));
        self::assertSame(ResolutionLayer::Override, $client->getDetails('force-checkout')->via);
    }

    public function testIsStaleRespectsPollInterval(): void
    {
        $this->http->push($this->jsonResponse(Fixtures::newCheckout()));
        $client = new Client($this->options(['pollInterval' => 30, 'pollJitter' => 0.0]));

        self::assertFalse($client->isStale());

        $this->clock->advance(29);
        self::assertFalse($client->isStale());

        $this->clock->advance(1);
        self::assertTrue($client->isStale());
    }

    public function testGetDetailsExplainsDecision(): void
    {
        $this->http->push($this->jsonResponse(Fixtures::newCheckout()));
        $client = new Client($this->options());

        $details = $client->getDetails('new-checkout', 'user-789');

        self::assertTrue($details->value);
        self::assertSame(ResolutionLayer::Lottery, $details->via);
        self::assertSame(1, $details->bucket);

        $miss = $client->getDetails('missing', 'user-1');
        self::assertSame(ResolutionLayer::Default, $miss->via);
        self::assertNull($miss->value);
    }
}
