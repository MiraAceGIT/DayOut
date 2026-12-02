<?php
declare(strict_types=1);

namespace App\Controller\Middleware;

use App\Core\Http\RateLimit;
use App\Core\Response;

final class RegistrationRateLimit extends RateLimit
{
    protected const BUCKET = 'registration';

    protected function maxHits(): int
    {
        return $this->config->rateLimitRegistrations;
    }

    protected function keepsHit(?Response $response): bool
    {
        return $response !== null && $response->status < 400;
    }
}
