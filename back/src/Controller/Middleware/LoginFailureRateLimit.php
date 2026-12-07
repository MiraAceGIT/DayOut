<?php
declare(strict_types=1);

namespace App\Controller\Middleware;

use App\Core\Http\RateLimit;
use App\Core\Response;

abstract class LoginFailureRateLimit extends RateLimit
{
    protected const WINDOW_SECONDS = 900;

    protected function keepsHit(?Response $response): bool
    {
        return $response === null || $response->status >= 400;
    }
}
