<?php
declare(strict_types=1);

namespace Tests\Unit\Shared;

use App\Shared\Uuid7;
use DateTimeImmutable;
use Tests\TestCase;

final class Uuid7Test extends TestCase
{
    public function testFormatVersionAndVariant(): void
    {
        for ($i = 0; $i < 200; $i++) {
            $uuid = Uuid7::generate();
            $this->assertTrue(preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D', $uuid) === 1, "36 chars, lowercase: $uuid");
            $this->assertSame('7', $uuid[14], "version 7: $uuid");
            $this->assertTrue(in_array($uuid[19], ['8', '9', 'a', 'b'], true), "RFC 4122 variant (10xx): $uuid");
            $this->assertTrue(Uuid7::isValid($uuid), $uuid);
        }
    }

    public function testTimestampIsTheUnixTimeInMilliseconds(): void
    {
        $at = new DateTimeImmutable('2026-12-02T13:19:30.123Z');
        $uuid = Uuid7::generate($at);

        $this->assertSame(1796217570123, hexdec(str_replace('-', '', substr($uuid, 0, 13))));
        $before = (int) floor(microtime(true) * 1000);
        $now = hexdec(str_replace('-', '', substr(Uuid7::generate(), 0, 13)));
        $this->assertTrue($now >= $before && $now <= $before + 1000, 'current time');
    }

    /** Generes a la suite, meme dans la meme milliseconde : strictement croissants (tri = ordre de creation) et uniques. */
    public function testSuccessiveUuidsAreUniqueAndIncreasing(): void
    {
        $uuids = [];
        for ($i = 0; $i < 5000; $i++) {
            $uuids[] = Uuid7::generate();
        }
        $sorted = $uuids;
        sort($sorted, SORT_STRING);

        $this->assertSame($uuids, $sorted, 'already sorted');
        $this->assertCount(5000, array_unique($uuids));
    }

    public function testValidationRejectsOtherFormats(): void
    {
        foreach (['', 'abc', '1', '3f2504e0-4f89-41d3-9a0c-0305e82c3301', '01a19467-ebe8-7861-c998-7edaa05cdf57',
            '01A19467-EBE8-7861-9998-7EDAA05CDF57', '01a19467ebe8786199987edaa05cdf57', "01a19467-ebe8-7861-9998-7edaa05cdf57\n", 42, null] as $value) {
            $this->assertFalse(Uuid7::isValid($value), (string) json_encode($value));
        }
        $this->assertTrue(Uuid7::isValid('01a19467-ebe8-7861-9998-7edaa05cdf57'));
    }
}
