<?php
declare(strict_types=1);

namespace App\Controller\Middleware;

use App\Core\Http\RateLimit;
use App\Core\Http\RequireAuth;
use App\Core\Request;

final class EmailChangeRateLimit extends RateLimit
{
    protected const BUCKET = 'email_change';

    private const MAX_PER_HOUR = 5;

    protected function maxHits(): int
    {
        return self::MAX_PER_HOUR;
    }

    protected function key(Request $request): string
    {
        $userId = $request->attribute(RequireAuth::USER_ID);
        return is_string($userId) ? 'user:' . $userId : parent::key($request);
    }
}
