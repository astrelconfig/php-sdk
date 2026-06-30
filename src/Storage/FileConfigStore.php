<?php

declare(strict_types=1);

namespace Astrel\Sdk\Storage;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Persists the last-known-good config to a JSON file, written atomically
 * (temp file + rename) so a partial write can never be read back.
 *
 * Suitable as a cross-request cache in request-scoped PHP deployments and for
 * offline cold start.
 */
final class FileConfigStore implements ConfigStore
{
    private LoggerInterface $logger;

    public function __construct(
        private readonly string $path,
        ?LoggerInterface $logger = null,
    ) {
        $this->logger = $logger ?? new NullLogger();
    }

    public function load(): ?StoredConfig
    {
        if (!is_file($this->path)) {
            return null;
        }

        $raw = @file_get_contents($this->path);
        if ($raw === false) {
            $this->logger->warning('Astrel: failed to read config cache', ['path' => $this->path]);

            return null;
        }

        try {
            $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            $this->logger->warning('Astrel: config cache is not valid JSON', [
                'path' => $this->path,
                'error' => $e->getMessage(),
            ]);

            return null;
        }

        if (!is_array($data)) {
            return null;
        }

        return StoredConfig::fromArray($data);
    }

    public function save(StoredConfig $config): void
    {
        try {
            $json = json_encode($config->toArray(), JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            $this->logger->warning('Astrel: failed to encode config for cache', ['error' => $e->getMessage()]);

            return;
        }

        $dir = \dirname($this->path);
        if (!is_dir($dir) && !@mkdir($dir, 0o775, true) && !is_dir($dir)) {
            $this->logger->warning('Astrel: config cache directory is not writable', ['dir' => $dir]);

            return;
        }

        $tmp = $this->path . '.' . bin2hex(random_bytes(6)) . '.tmp';
        if (@file_put_contents($tmp, $json, LOCK_EX) === false) {
            $this->logger->warning('Astrel: failed to write config cache', ['path' => $this->path]);

            return;
        }

        if (!@rename($tmp, $this->path)) {
            @unlink($tmp);
            $this->logger->warning('Astrel: failed to commit config cache', ['path' => $this->path]);
        }
    }
}
