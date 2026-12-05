<?php
declare(strict_types=1);

namespace Tests\Unit\Model\Event;

use App\Core\ValidationException;
use App\Model\Event\EventCover;
use Tests\TestCase;

final class EventCoverTest extends TestCase
{
    /** PNG 1x1 valide. */
    public const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

    private string $dir;

    public function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/dayout-cover-' . bin2hex(random_bytes(4));
    }

    public function tearDown(): void
    {
        array_map('unlink', glob("$this->dir/*") ?: []);
        @rmdir($this->dir);
    }

    public function testStoresARealImageUnderARandomName(): void
    {
        $cover = new EventCover($this->dir);
        $url = $cover->store((string) base64_decode(self::PNG));
        $this->assertSame(1, preg_match('#^/uploads/events/[0-9a-f]{32}\.png$#', $url));
        $this->assertTrue(is_file($this->dir . '/' . basename($url)));

        $cover->delete($url);
        $this->assertFalse(is_file($this->dir . '/' . basename($url)));
    }

    public function testRefusesAnythingButASmallJpegPngOrWebp(): void
    {
        $cover = new EventCover($this->dir);
        foreach (['', '<?php echo 1; ?>', "GIF89a\x01\x00\x01\x00", str_repeat('a', EventCover::MAX_BYTES + 1)] as $bytes) {
            $this->assertThrows(ValidationException::class, fn () => $cover->store($bytes));
        }
        $this->assertSame([], glob("$this->dir/*") ?: []);
    }

    public function testOnlyDeletesItsOwnFiles(): void
    {
        $cover = new EventCover($this->dir);
        $url = $cover->store((string) base64_decode(self::PNG));
        foreach (['https://example.org/a.png', '/uploads/events/../../index.php', null] as $other) {
            $cover->delete($other);
        }
        $this->assertTrue(is_file($this->dir . '/' . basename($url)));
    }
}
