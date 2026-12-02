<?php
declare(strict_types=1);

namespace App\Controller\Middleware;

use App\Core\Http\RateLimit;

final class RegistrationAttemptRateLimit extends RateLimit
{
    protected const BUCKET = 'registration_attempt';

    protected function maxHits(): int
    {
        return $this->config->rateLimitRegistrationAttempts;
    }
}
