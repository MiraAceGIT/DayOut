<?php
declare(strict_types=1);

namespace App\Shared;

final class Geo
{
    public const LATITUDE_RULE = 'number|min:-90|max:90';

    public const LONGITUDE_RULE = 'number|min:-180|max:180';

    private const EARTH_RADIUS_M = 6371000.0;

    public static function distanceMeters(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * self::EARTH_RADIUS_M * asin(min(1.0, sqrt($a)));
    }
}
