<?php
declare(strict_types=1);

namespace App\Controller\Middleware;

use App\Core\Http\RateLimit;

final class AvatarUploadRateLimit extends RateLimit
{
    use PerUserKey;

    protected const BUCKET = 'avatar_upload';

    private const MAX_PER_HOUR = 20;

    protected function maxHits(): int
    {
        return self::MAX_PER_HOUR;
    }
}
