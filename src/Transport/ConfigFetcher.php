<?php

declare(strict_types=1);

namespace Astrel\Sdk\Transport;

use Astrel\Sdk\Exception\TransportException;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface as HttpClient;
use Psr\Http\Message\RequestFactoryInterface;

/**
 * Fetches the published config over HTTPS from the public CDN using a PSR-18
 * client, with conditional-request support via ETag / If-None-Match.
 *
 * The config is served anonymously from a CDN, so the request carries no
 * credentials. It does no retry/backoff bookkeeping itself (the client owns
 * that): it either returns a {@see FetchResult} or throws
 * {@see TransportException}.
 */
final class ConfigFetcher
{
    public function __construct(
        private readonly string $endpoint,
        private readonly HttpClient $http,
        private readonly RequestFactoryInterface $requestFactory,
        private readonly string $userAgent,
    ) {
    }

    /**
     * @throws TransportException on network error, unexpected status or bad body
     */
    public function fetch(?string $etag): FetchResult
    {
        $request = $this->requestFactory->createRequest('GET', $this->endpoint)
            ->withHeader('Accept', 'application/json')
            ->withHeader('User-Agent', $this->userAgent);

        if ($etag !== null && $etag !== '') {
            $request = $request->withHeader('If-None-Match', $etag);
        }

        try {
            $response = $this->http->sendRequest($request);
        } catch (ClientExceptionInterface $e) {
            throw new TransportException('Failed to fetch Astrel config: ' . $e->getMessage(), 0, $e);
        }

        $status = $response->getStatusCode();

        if ($status === 304) {
            return FetchResult::notModified();
        }

        if ($status < 200 || $status >= 300) {
            throw new TransportException(sprintf('Astrel config endpoint returned HTTP %d', $status));
        }

        $body = (string) $response->getBody();
        try {
            $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new TransportException('Astrel config response was not valid JSON: ' . $e->getMessage(), 0, $e);
        }

        if (!is_array($data)) {
            throw new TransportException('Astrel config response must be a JSON object');
        }

        $newEtag = $response->getHeaderLine('ETag');

        return FetchResult::updated($data, $newEtag !== '' ? $newEtag : null);
    }
}
