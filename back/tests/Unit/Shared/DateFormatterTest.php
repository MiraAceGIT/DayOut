<?php
declare(strict_types=1);

namespace Tests\Unit\Shared;

use App\Shared\DateFormatter;
use DateTimeImmutable;
use Tests\TestCase;

final class DateFormatterTest extends TestCase
{
    public function testUtcIsShownInParisTimeInWinterAndSummer(): void
    {
        $this->assertSame('samedi 12 décembre 2026 à 9 h 30', DateFormatter::longDateTime('2026-12-12T08:30:00+00:00'));
        $this->assertSame('mercredi 15 juillet 2026 à 20 h 00', DateFormatter::longDateTime('2026-07-15T18:00:00+00:00'));
    }

    public function testTheParisDateCanBeTheNextDay(): void
    {
        $this->assertSame('vendredi 1er janvier 2027', DateFormatter::longDate('2026-12-31T23:30:00+00:00'));
        $this->assertSame('0 h 30', DateFormatter::time('2026-12-31T23:30:00+00:00'));
    }

    public function testTheFirstOfTheMonthIsWrittenFirst(): void
    {
        $this->assertSame('jeudi 1er juillet 2027', DateFormatter::longDate('2027-07-01T10:00:00+00:00'));
        $this->assertSame('vendredi 2 juillet 2027', DateFormatter::longDate('2027-07-02T10:00:00+00:00'));
    }

    public function testADateTimeObjectGivesTheSameTextAsItsIsoString(): void
    {
        $this->assertSame(
            DateFormatter::longDateTime('2026-12-12T08:30:00+00:00'),
            DateFormatter::longDateTime(new DateTimeImmutable('2026-12-12 09:30:00', new \DateTimeZone('Europe/Paris'))),
        );
    }
}
