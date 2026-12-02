<?php
declare(strict_types=1);

namespace App\Controller\Middleware;

use App\Core\Http\RateLimit;

final class RegistrationRateLimit extends RateLimit
{
    protected const BUCKET = 'registration';

    protected const COUNT_ONLY_SUCCESS = true;

    protected function maxHits(): int
    {
        return $this->config->rateLimitRegistrations;
    }
}
