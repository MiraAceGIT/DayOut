<?php
declare(strict_types=1);

namespace App\Model\Route;

use DateTimeImmutable;

interface RoutePlanner
{
    /**
     * @param DateTimeImmutable|null $arriveBy heure d'arrivée souhaitée ; null = départ maintenant
     * @throws RouteException
     */
    public function plan(TravelMode $mode, GeoPoint $from, GeoPoint $to, ?DateTimeImmutable $arriveBy): RouteDto;
}
