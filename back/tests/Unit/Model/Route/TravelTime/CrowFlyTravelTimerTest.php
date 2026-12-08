<?php
declare(strict_types=1);

namespace Tests\Unit\Model\Route\TravelTime;

use App\Model\Route\GeoPoint;
use App\Model\Route\TravelMode;
use App\Model\Route\TravelTime\CrowFlyTravelTimer;
use App\Model\Route\TravelTime\TravelSource;
use App\Model\Route\TravelTime\TravelTime;
use Tests\TestCase;

final class CrowFlyTravelTimerTest extends TestCase
{
    private const REPUBLIQUE = [48.8675, 2.3636];
    private const CITE_U = [48.8196, 2.3387];

    private static function time(TravelMode $mode, array $from, array $to): TravelTime
    {
        return (new CrowFlyTravelTimer())->travelTime($mode, new GeoPoint(...$from), new GeoPoint(...$to), '2027-01-16T12:00:00+00:00');
    }

    public function testHaversineDistanceWithADetourAndTheModeSpeed(): void
    {
        $walking = self::time(TravelMode::Walking, self::REPUBLIQUE, self::CITE_U);
        $transit = self::time(TravelMode::Transit, self::REPUBLIQUE, self::CITE_U);
        $cycling = self::time(TravelMode::Cycling, self::REPUBLIQUE, self::CITE_U);

        $this->assertSame([5629, TravelSource::Estimate, []], [$walking->distanceMeters, $walking->source, $walking->path]);
        $this->assertSame(5640, $walking->durationSeconds, '5.63 km x 1.3 at 1.3 m/s, rounded up to the minute');
        $this->assertSame(1800, $transit->durationSeconds, 'at 5 m/s + 5 min of waiting');
        $this->assertTrue($cycling->durationSeconds < $transit->durationSeconds && $transit->durationSeconds < $walking->durationSeconds);
        foreach ([$walking, $transit, $cycling] as $travel) {
            $this->assertSame(0, $travel->durationSeconds % 60);
        }
    }

    public function testSamePlaceTakesNoTime(): void
    {
        $this->assertSame(0, self::time(TravelMode::Transit, self::REPUBLIQUE, [48.8680, 2.3640])->durationSeconds);
    }
}
