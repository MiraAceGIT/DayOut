<?php
declare(strict_types=1);

namespace App\Core\Http;

use App\Core\Config;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use Throwable;

abstract class RateLimit implements Middleware
{
    protected const BUCKET = '';

    protected const WINDOW_SECONDS = 3600;

    protected const COUNT_ONLY_SUCCESS = false;

    public function __construct(
        private readonly RateLimiter $limiter,
        private readonly ClientIp $clientIp,
        protected readonly Config $config,
    ) {
    }

    abstract protected function maxHits(): int;

    public function process(Request $request, callable $next): Response
    {
        $key = $this->clientIp->keyOf($request);

        // Compte AVANT de traiter : sinon toute une rafale parallele passerait pendant la premiere requete.
        $hitId = $this->limiter->hit(static::BUCKET, $key, static::WINDOW_SECONDS);
        if ($this->limiter->count(static::BUCKET, $key, static::WINDOW_SECONDS) > $this->maxHits()) {
            $this->limiter->cancel($hitId);
            $wait = $this->limiter->secondsUntilFree(static::BUCKET, $key, static::WINDOW_SECONDS);
            throw new HttpException(429, 'TOO_MANY_REQUESTS', 'Too many requests, try again later',
                ['retryAfter' => $wait], null, ['Retry-After' => (string) $wait]);
        }
        if (!static::COUNT_ONLY_SUCCESS) {
            return $next($request);
        }

        try {
            $response = $next($request);
        } catch (Throwable $e) {
            $this->limiter->cancel($hitId);
            throw $e;
        }
        if ($response->status >= 400) {
            $this->limiter->cancel($hitId);
        }
        return $response;
    }
}
