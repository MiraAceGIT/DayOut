<?php
declare(strict_types=1);

namespace App\Model\Route\TravelTime;

use App\Model\Route\GeoPoint;
use App\Model\Route\RouteException;
use App\Model\Route\RouteSectionDto;
use App\Model\Route\RouteService;
use App\Model\Route\TravelMode;

/** Calculateur d'itineraire (OSRM, PRIM) ; l'estimation a vol d'oiseau prend le relais s'il echoue ou n'a pas de trajet. */
final class RoutedTravelTimer implements TravelTimer
{
    public function __construct(
        private readonly RouteService $routes,
        private readonly CrowFlyTravelTimer $estimate,
    ) {
    }

    public function travelTime(TravelMode $mode, GeoPoint $from, GeoPoint $to, string $arriveForStartAt): TravelTime
    {
        try {
            $route = $this->routes->between($mode, $from, $to, $arriveForStartAt);
        } catch (RouteException) {
            return $this->estimate->travelTime($mode, $from, $to, $arriveForStartAt);
        }

        $path = array_merge(...array_map(static fn (RouteSectionDto $s): array => $s->path, $route->sections));
        $distance = $route->distanceMeters ?? $this->estimate->travelTime($mode, $from, $to, $arriveForStartAt)->distanceMeters;

        return new TravelTime($mode, $route->durationSeconds, $distance, TravelSource::Routing, $path);
    }
}
