<?php
declare(strict_types=1);

namespace App\Controller\Middleware;

use App\Core\Http\RateLimit;

/** Compteur à part : chaque calcul consomme le quota PRIM ou le fair-use d'OSRM. */
final class RouteRateLimit extends RateLimit
{
    protected const BUCKET = 'routes';

    protected function maxHits(): int
    {
        return $this->config->rateLimitRoutes;
    }
}
