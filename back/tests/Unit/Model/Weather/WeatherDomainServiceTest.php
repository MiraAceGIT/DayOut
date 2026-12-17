<?php
declare(strict_types=1);

namespace Tests\Unit\Model\Weather;

use App\Model\Weather\WeatherDomainService;
use DateTimeImmutable;
use Tests\TestCase;

final class WeatherDomainServiceTest extends TestCase
{
    /** Heure de Paris : les evenements de janvier sont en UTC+1. */
    private static function at(string $paris): DateTimeImmutable
    {
        return new DateTimeImmutable($paris, new \DateTimeZone('Europe/Paris'));
    }

    /** @param list<DateTimeImmutable> $days */
    private static function dates(array $days): array
    {
        return array_map(static fn (DateTimeImmutable $d): string => $d->format('Y-m-d'), $days);
    }

    /** @param list<string> $hours */
    private static function clock(array $hours): array
    {
        return array_map(static fn (string $h): string => substr($h, 11), $hours);
    }

    public function testAnEveningOrANightOutIsASingleDay(): void
    {
        $now = self::at('2027-01-10 12:00');

        $this->assertSame(['2027-01-15'], self::dates(WeatherDomainService::days(
            self::at('2027-01-15 18:00'), self::at('2027-01-15 23:00'), $now)));
        $this->assertSame(['2027-01-15'], self::dates(WeatherDomainService::days(
            self::at('2027-01-15 22:00'), self::at('2027-01-16 02:00'), $now)), 'fin avant 6 h : la veille');
    }

    public function testAFestivalShowsEachDayFromTodayOnceItHasStarted(): void
    {
        $start = self::at('2027-01-15 10:00');
        $end = self::at('2027-01-17 18:00');

        $this->assertSame(['2027-01-15', '2027-01-16', '2027-01-17'],
            self::dates(WeatherDomainService::days($start, $end, self::at('2027-01-10 12:00'))));
        $this->assertSame(['2027-01-16', '2027-01-17'],
            self::dates(WeatherDomainService::days($start, $end, self::at('2027-01-16 12:00'))));
        $this->assertSame(['2027-01-15'], self::dates(WeatherDomainService::days(
            self::at('2027-01-15 22:00'), self::at('2027-01-16 02:00'), self::at('2027-01-16 01:00'))), 'encore la soiree de la veille');
    }

    public function testALongEventShowsSevenDaysAtMost(): void
    {
        $days = WeatherDomainService::days(self::at('2027-01-15 10:00'), self::at('2027-01-29 18:00'), self::at('2027-01-10 12:00'));

        $this->assertCount(7, $days);
        $this->assertSame(['2027-01-15', '2027-01-21'], [$days[0]->format('Y-m-d'), $days[6]->format('Y-m-d')]);
    }

    public function testShowsEveryHourOfAShortEvent(): void
    {
        $start = self::at('2027-01-15 18:00');

        $this->assertSame(['18:00', '19:00', '20:00', '21:00', '22:00'],
            self::clock(WeatherDomainService::hours($start, $start, self::at('2027-01-15 23:00'))));
        $this->assertSame(['22:00', '23:00'], self::clock(WeatherDomainService::hours(
            self::at('2027-01-15 22:00'), self::at('2027-01-15 22:00'), self::at('2027-01-16 02:00'))), 'pas la nuit du lendemain');
        $this->assertSame(['23:00'], self::clock(WeatherDomainService::hours(
            self::at('2027-01-15 23:30'), self::at('2027-01-15 23:30'), self::at('2027-01-15 23:50'))));
    }

    public function testSpreadsFiveHoursOverALongDayStartingAtEightOnTheFollowingDays(): void
    {
        $start = self::at('2027-01-15 10:00');
        $end = self::at('2027-01-17 18:00');

        $this->assertSame(['10:00', '13:00', '17:00', '20:00', '23:00'],
            self::clock(WeatherDomainService::hours(self::at('2027-01-15'), $start, $end)), 'premier jour : des 10 h');
        $this->assertSame(['08:00', '12:00', '16:00', '19:00', '23:00'],
            self::clock(WeatherDomainService::hours(self::at('2027-01-16'), $start, $end)), 'jour plein : de 8 h a minuit');
        $this->assertSame(['08:00', '10:00', '13:00', '15:00', '17:00'],
            self::clock(WeatherDomainService::hours(self::at('2027-01-17'), $start, $end)), 'dernier jour : jusqu\'a 18 h');
    }

    public function testHoursFollowParisTimeInSummerToo(): void
    {
        $start = new DateTimeImmutable('2027-06-12T16:00:00+00:00'); // 18 h a Paris

        $this->assertSame(['2027-06-12T18:00', '2027-06-12T19:00'],
            WeatherDomainService::hours($start, $start, new DateTimeImmutable('2027-06-12T18:00:00+00:00')));
    }

    public function testTheForecastReachesSixteenDaysAhead(): void
    {
        $this->assertSame('2027-01-25', WeatherDomainService::lastForecastDay(self::at('2027-01-10 12:00'))->format('Y-m-d'));
        $this->assertSame('2027-01-15', WeatherDomainService::availableFrom(self::at('2027-01-30 18:00'))->format('Y-m-d'));
    }

    public function testRainIsLikelyFromSixtyPercent(): void
    {
        $this->assertTrue(WeatherDomainService::rainLikely([10, 60, 20]));
        $this->assertFalse(WeatherDomainService::rainLikely([59, 40]));
        $this->assertFalse(WeatherDomainService::rainLikely([]));
    }
}
