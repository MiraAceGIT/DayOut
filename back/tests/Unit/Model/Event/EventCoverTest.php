<?php
declare(strict_types=1);

namespace Tests\Unit\Model\Event;

use App\Core\Validation\ValidationException;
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
        $this->assertSame(1, preg_match('#^/uploads/events/[0-9a-f]{32}\.webp$#', $url), 're-encoded as WebP');
        $this->assertSame(IMAGETYPE_WEBP, getimagesize($this->dir . '/' . basename($url))[2] ?? null);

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

    public function testDropsMetadataAndRefusesHugeImages(): void
    {
        $cover = new EventCover($this->dir);
        $jpeg = $this->jpeg(8, 8);
        $tagged = substr($jpeg, 0, 2) . "\xFF\xE1\x00\x12Exif\x00\x00GPS-SECRET" . substr($jpeg, 2);
        $url = $cover->store($tagged);
        $this->assertFalse(str_contains((string) file_get_contents($this->dir . '/' . basename($url)), 'GPS-SECRET'), 'metadata dropped');

        $side = EventCover::MAX_SIDE + 1;
        $this->assertThrows(ValidationException::class, fn () => $cover->store($this->jpeg($side, 1)));
    }

    /**
     * @param positive-int $width
     * @param positive-int $height
     */
    private function jpeg(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height) ?: throw new \LogicException();
        ob_start();
        imagejpeg($image);
        return (string) ob_get_clean();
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
