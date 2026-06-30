<?php

declare(strict_types=1);

namespace Astrel\Sdk\Tests\Unit;

use Astrel\Sdk\Storage\FileConfigStore;
use Astrel\Sdk\Storage\StoredConfig;
use Astrel\Sdk\Tests\Support\Fixtures;
use PHPUnit\Framework\TestCase;

final class FileConfigStoreTest extends TestCase
{
    private string $path;

    protected function setUp(): void
    {
        $this->path = sys_get_temp_dir() . '/astrel-test-' . bin2hex(random_bytes(6)) . '/config.json';
    }

    protected function tearDown(): void
    {
        if (is_file($this->path)) {
            @unlink($this->path);
            @rmdir(\dirname($this->path));
        }
    }

    public function testRoundTrip(): void
    {
        $store = new FileConfigStore($this->path);
        $store->save(new StoredConfig(Fixtures::newCheckout(), '"etag-1"', 1234));

        $loaded = $store->load();

        self::assertNotNull($loaded);
        self::assertSame('"etag-1"', $loaded->etag);
        self::assertSame(1234, $loaded->fetchedAt);
        self::assertSame(Fixtures::newCheckout(), $loaded->payload);
    }

    public function testLoadReturnsNullWhenMissing(): void
    {
        $store = new FileConfigStore($this->path);

        self::assertNull($store->load());
    }

    public function testLoadReturnsNullForCorruptFile(): void
    {
        @mkdir(\dirname($this->path), 0o775, true);
        file_put_contents($this->path, 'not json {');

        $store = new FileConfigStore($this->path);

        self::assertNull($store->load());
    }
}
