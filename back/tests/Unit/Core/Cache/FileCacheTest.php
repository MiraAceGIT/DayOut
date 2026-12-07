<?php
declare(strict_types=1);

namespace Tests\Unit\Core\Cache;

use App\Core\Cache\FileCache;
use Tests\Support\FixedClock;
use Tests\TestCase;

final class FileCacheTest extends TestCase
{
    private string $dir;
    private FixedClock $clock;

    public function setUp(): void
    {
        $this->dir = getenv('TEST_TMP_DIR') . '/cache-' . bin2hex(random_bytes(4));
        $this->clock = new FixedClock();
    }

    public function testKeepsAValueUntilItExpires(): void
    {
        $cache = new FileCache($this->dir, $this->clock);
        $this->assertSame(null, $cache->get('k'), 'missing');

        $cache->set('k', ['a' => 1], 3600);
        $this->assertSame(['a' => 1], $cache->get('k'));
        $this->assertSame(null, $cache->get('other'));

        $this->clock->advance('PT59M');
        $this->assertSame(['a' => 1], $cache->get('k'));
        $this->clock->advance('PT1M');
        $this->assertSame(null, $cache->get('k'), 'expired');
    }

    public function testIgnoresACorruptedEntry(): void
    {
        $cache = new FileCache($this->dir, $this->clock);
        $cache->set('k', 'v', 60);
        foreach (glob("$this->dir/*.json") ?: [] as $file) {
            file_put_contents($file, '{not json');
        }
        $this->assertSame(null, $cache->get('k'));
    }

    public function testAnEmptyDirectoryDisablesTheCache(): void
    {
        $cache = new FileCache('', $this->clock);
        $cache->set('k', 'v', 60);
        $this->assertSame(null, $cache->get('k'));
    }
}
