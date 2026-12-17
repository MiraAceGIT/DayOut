<?php
declare(strict_types=1);

namespace App\Controller\Middleware;

use App\Core\Http\RateLimit;

final class EmailChangeRateLimit extends RateLimit
{
    use PerUserKey;

    protected const BUCKET = 'email_change';

    private const MAX_PER_HOUR = 5;

    protected function maxHits(): int
    {
        return self::MAX_PER_HOUR;
    }
}
