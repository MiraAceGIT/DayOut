<?php
declare(strict_types=1);

namespace Tests\Unit\Model\EventRegistration\Attendance;

use App\Model\EventRegistration\Attendance\CheckInQrCode;
use chillerlan\QRCode\QRCode;
use Tests\TestCase;

final class CheckInQrCodeTest extends TestCase
{
    private const TOKEN = '3f9a1c0b77de0a419b2ec5f04d18e6a3';

    public function testThePngHoldsOnlyTheTokenAndIsLargeEnoughToScan(): void
    {
        $png = CheckInQrCode::png(self::TOKEN);

        $this->assertSame("\x89PNG\r\n\x1a\n", substr($png, 0, 8));
        [$width, $height] = getimagesizefromstring($png) ?: [0, 0];
        $this->assertSame($width, $height);
        $this->assertTrue($width >= 200, "at least 200 px wide, got $width");
        $this->assertSame(self::TOKEN, (string) (new QRCode())->readFromBlob($png));
    }
}
