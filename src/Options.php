<?php

declare(strict_types=1);

namespace Astrel\Sdk;

use Astrel\Sdk\Clock\Clock;
use Astrel\Sdk\Clock\SystemClock;
use Astrel\Sdk\Storage\ConfigStore;
use Astrel\Sdk\Storage\InMemoryConfigStore;
use Astrel\Sdk\Telemetry\NullTelemetrySink;
use Astrel\Sdk\Telemetry\TelemetrySink;
use Psr\Http\Client\ClientInterface as HttpClient;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Immutable client configuration. Construct with named arguments:
 *
 *     $options = new Options(
 *         endpoint: 'https://cdn.astrel.io/slashequip/VckB6Of34b/development.json',
 *     );
 *
 * Config is fetched anonymously from a public CDN — there is no authentication.
 * The endpoint follows the pattern:
 *
 *     https://cdn.astrel.io/{teamSlug}/{projectId}/{environment}.json
 *
 * where {environment} is typically "production" or "development".
 *
 * Only `endpoint` is required; everything else has a sensible default. The HTTP
 * client and PSR-17 request factory are auto-discovered (php-http/discovery)
 * when not supplied.
 */
final class Options
{
    /**
     * @param string                       $endpoint      HTTPS CDN URL of the published config
     * @param int                          $pollInterval  seconds after which config is considered stale
     * @param float                        $pollJitter    fraction (0..1) of random jitter applied to the
     *                                                    poll interval to avoid synchronised "thundering herd"
     *                                                    refreshes across processes (e.g. 0.2 = ±20%)
     * @param bool                         $fetchOnInit   fetch synchronously when the client is constructed
     * @param int                          $backoffBaseSeconds initial retry delay after a failed fetch
     * @param int                          $backoffMaxSeconds  maximum retry delay
     * @param bool                         $telemetryEnabled   emit exposure events
     * @param Clock                        $clock
     * @param LoggerInterface              $logger
     * @param ConfigStore                  $store         last-known-good persistence
     * @param TelemetrySink                $telemetry
     * @param HttpClient|null              $httpClient    PSR-18 client; auto-discovered if null
     * @param RequestFactoryInterface|null $requestFactory PSR-17 factory; auto-discovered if null
     */
    public function __construct(
        public readonly string $endpoint,
        public readonly int $pollInterval = 60,
        public readonly float $pollJitter = 0.2,
        public readonly bool $fetchOnInit = true,
        public readonly int $backoffBaseSeconds = 1,
        public readonly int $backoffMaxSeconds = 300,
        public readonly bool $telemetryEnabled = true,
        public readonly Clock $clock = new SystemClock(),
        public readonly LoggerInterface $logger = new NullLogger(),
        public readonly ConfigStore $store = new InMemoryConfigStore(),
        public readonly TelemetrySink $telemetry = new NullTelemetrySink(),
        public readonly ?HttpClient $httpClient = null,
        public readonly ?RequestFactoryInterface $requestFactory = null,
    ) {
        if ($endpoint === '') {
            throw new \InvalidArgumentException('Astrel Options: endpoint must not be empty');
        }
        if ($pollInterval < 0) {
            throw new \InvalidArgumentException('Astrel Options: pollInterval must not be negative');
        }
        if ($pollJitter < 0.0 || $pollJitter >= 1.0) {
            throw new \InvalidArgumentException('Astrel Options: pollJitter must be in the range [0, 1)');
        }
    }
}
