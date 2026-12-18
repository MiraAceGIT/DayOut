<?php
declare(strict_types=1);

namespace App\Controller\Middleware;

final class PasswordCheckRateLimit extends LoginFailureRateLimit
{
    use PerUserKey;

    protected const BUCKET = 'password_check_failure';

    protected function maxHits(): int
    {
        return $this->config->rateLimitLoginFailuresPerAccount;
    }
}
