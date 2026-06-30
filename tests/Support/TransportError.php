<?php

declare(strict_types=1);

namespace Astrel\Sdk\Tests\Support;

use Psr\Http\Client\ClientExceptionInterface;

/**
 * A PSR-18 client exception usable in the {@see QueueHttpClient} to simulate
 * network failures.
 */
final class TransportError extends \RuntimeException implements ClientExceptionInterface
{
}
