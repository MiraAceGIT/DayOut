<?php
declare(strict_types=1);

namespace App\Model\Route\Provider;

use App\Model\Route\GeoPoint;
use App\Model\Route\RouteDto;
use App\Model\Route\RouteException;
use App\Model\Route\TravelMode;
use DateTimeImmutable;

interface RoutePlanner
{
    /**
     * @param DateTimeImmutable|null $arriveBy heure d'arrivée souhaitée ; null = départ maintenant
     * @throws RouteException
     */
    public function plan(TravelMode $mode, GeoPoint $from, GeoPoint $to, ?DateTimeImmutable $arriveBy): RouteDto;
}
