<?php
declare(strict_types=1);

namespace App\Model\Route\TravelTime;

use App\Model\Route\GeoPoint;
use App\Model\Route\TravelMode;
use App\Shared\Geo;

/** Estimation sans appel externe : distance a vol d'oiseau allongee d'un detour moyen, vitesse moyenne du mode. */
final class CrowFlyTravelTimer implements TravelTimer
{
    /** Rapport moyen distance par la rue / vol d'oiseau en ville. */
    private const DETOUR_FACTOR = 1.3;

    /** En deca, meme lieu : aucun trajet. */
    private const SAME_PLACE_METERS = 100;

    /** [vitesse moyenne en m/s, temps fixe en s : attente, stationnement, prise du velo]. */
    private const PROFILES = [
        'walking' => [1.3, 0],
        'cycling' => [4.5, 60],
        'driving' => [6.9, 300],
        'transit' => [5.0, 300],
    ];

    public function travelTime(TravelMode $mode, GeoPoint $from, GeoPoint $to, string $arriveForStartAt): TravelTime
    {
        $distance = (int) round(Geo::distanceMeters($from->lat, $from->lng, $to->lat, $to->lng));
        return new TravelTime($mode, self::seconds($mode, $distance), $distance, TravelSource::Estimate);
    }

    private static function seconds(TravelMode $mode, int $distanceMeters): int
    {
        if ($distanceMeters < self::SAME_PLACE_METERS) {
            return 0;
        }
        [$speed, $overhead] = self::PROFILES[$mode->value];
        $seconds = $distanceMeters * self::DETOUR_FACTOR / $speed + $overhead;
        return (int) (ceil($seconds / 60) * 60);
    }
}
