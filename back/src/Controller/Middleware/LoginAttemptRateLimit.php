<?php
declare(strict_types=1);

namespace App\Controller\Middleware;

final class LoginAttemptRateLimit extends LoginFailureRateLimit
{
    protected const BUCKET = 'login_failure_client';

    protected function maxHits(): int
    {
        return $this->config->rateLimitLoginFailuresPerClient;
    }
}
