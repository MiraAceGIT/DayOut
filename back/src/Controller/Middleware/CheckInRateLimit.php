<?php
declare(strict_types=1);

namespace App\Controller\Middleware;

use App\Core\Http\RateLimit;
use App\Core\Http\RequireAuth;
use App\Core\Request;
use App\Core\Response;

/** Scans refuses, par createur : freine qui essaierait des codes au hasard. Un scan valide ne compte pas. */
final class CheckInRateLimit extends RateLimit
{
    protected const BUCKET = 'check_in_failure';

    protected const WINDOW_SECONDS = 900;

    protected function maxHits(): int
    {
        return $this->config->rateLimitCheckInFailures;
    }

    protected function key(Request $request): string
    {
        $userId = $request->attribute(RequireAuth::USER_ID);
        return is_string($userId) ? 'user:' . $userId : parent::key($request);
    }

    protected function keepsHit(?Response $response): bool
    {
        return $response === null || $response->status >= 400;
    }
}
