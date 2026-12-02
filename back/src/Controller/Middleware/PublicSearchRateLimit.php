<?php
declare(strict_types=1);

namespace App\Controller\Middleware;

use App\Core\Http\RateLimit;

final class PublicSearchRateLimit extends RateLimit
{
    protected const BUCKET = 'public_search';

    protected function maxHits(): int
    {
        return $this->config->rateLimitPublicSearch;
    }
}
