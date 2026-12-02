<?php
declare(strict_types=1);

namespace App\Controller\Middleware;

use App\Core\Http\RateLimit;

final class EmailVerificationRateLimit extends RateLimit
{
    protected const BUCKET = 'email_verification';

    protected function maxHits(): int
    {
        return $this->config->rateLimitEmailVerifications;
    }
}
