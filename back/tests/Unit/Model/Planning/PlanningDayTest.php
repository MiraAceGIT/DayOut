<?php
declare(strict_types=1);

namespace Tests\Unit\Model\Planning;

use App\Model\Planning\PlanningDay;
use Tests\TestCase;

final class PlanningDayTest extends TestCase
{
    public function testTheDayRunsFromMidnightToMidnightInParis(): void
    {
        $day = PlanningDay::of('2027-01-16');

        $this->assertTrue($day->overlaps('2027-01-15T23:00:00+00:00', '2027-01-15T23:30:00+00:00'), '00:00 Paris');
        $this->assertFalse($day->overlaps('2027-01-15T22:00:00+00:00', '2027-01-15T23:00:00+00:00'), 'ends at midnight');
        $this->assertTrue($day->overlaps('2027-01-16T22:30:00+00:00', '2027-01-17T02:00:00+00:00'), 'starts 23:30 Paris');
        $this->assertFalse($day->overlaps('2027-01-16T23:00:00+00:00', '2027-01-17T02:00:00+00:00'), 'starts at next midnight');
        $this->assertTrue($day->overlaps('2027-01-14T09:00:00+00:00', '2027-01-18T09:00:00+00:00'), 'multi-day event');
    }

    public function testFollowsSummerTime(): void
    {
        $day = PlanningDay::of('2027-07-10');

        $this->assertTrue($day->overlaps('2027-07-09T22:00:00+00:00', '2027-07-09T22:30:00+00:00'), '00:00 Paris = 22:00 UTC');
        $this->assertFalse($day->overlaps('2027-07-10T22:00:00+00:00', '2027-07-10T23:00:00+00:00'));
    }
}
