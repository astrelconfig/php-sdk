<?php

declare(strict_types=1);

/**
 * Minimal end-to-end example. Run with:
 *
 *     ASTREL_ENDPOINT=https://cdn.astrel.io/slashequip/VckB6Of34b/development.json \
 *     php examples/quickstart.php [identifier]
 */

require __DIR__ . '/../vendor/autoload.php';

use Astrel\Sdk\Astrel;
use Astrel\Sdk\Options;
use Astrel\Sdk\Telemetry\CallbackTelemetrySink;
use Astrel\Sdk\Telemetry\ExposureEvent;

// Endpoint pattern: https://cdn.astrel.io/{teamSlug}/{projectId}/{environment}.json
$endpoint = getenv('ASTREL_ENDPOINT') ?: 'https://cdn.astrel.io/slashequip/VckB6Of34b/development.json';
$identifier = $argv[1] ?? 'user-789';

$client = Astrel::init(new Options(
    endpoint: $endpoint,
    telemetry: new CallbackTelemetrySink(function (ExposureEvent $event): void {
        fwrite(STDERR, 'exposure: ' . json_encode($event->toArray()) . PHP_EOL);
    }),
));

if (!$client->isReady()) {
    fwrite(STDERR, "Config not loaded (offline?). Falling back to defaults.\n");
}

$enabled = $client->getBoolean('new-checkout', $identifier, fallback: false);
printf("new-checkout for %s: %s\n", $identifier, $enabled ? 'on' : 'off');

$details = $client->getDetails('new-checkout', $identifier);
printf("  decided via: %s\n", $details->via->value);

$client->shutdown();
