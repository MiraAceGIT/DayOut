<?php
declare(strict_types=1);

namespace App\Controller\Middleware;

use App\Core\Http\RateLimit;

/**
 * GET /v1/events et GET /v1/creators : recherches publiques par client et par heure, un seul compteur pour les deux
 * (RATE_LIMIT_PUBLIC_SEARCH_PER_HOUR, 300 par defaut). Genereuse : la carte recharge a chaque deplacement ou
 * changement de rayon ; elle borne seulement un robot qui aspire l'API ou la charge (filtre Haversine).
 */
final class PublicSearchRateLimit extends RateLimit
{
    protected const BUCKET = 'public_search';

    protected function maxHits(): int
    {
        return $this->config->rateLimitPublicSearch;
    }
}
