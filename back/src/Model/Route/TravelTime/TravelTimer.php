<?php
declare(strict_types=1);

namespace App\Model\Route\TravelTime;

use App\Model\Route\GeoPoint;
use App\Model\Route\TravelMode;

interface TravelTimer
{
    /** @param string $arriveForStartAt heure de debut (ISO 8601) du lieu d'arrivee, pour viser un horaire en transports */
    public function travelTime(TravelMode $mode, GeoPoint $from, GeoPoint $to, string $arriveForStartAt): TravelTime;
}
