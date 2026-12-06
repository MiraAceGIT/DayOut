<?php
declare(strict_types=1);

namespace App\Core\Http;

use App\Core\Config;
use App\Core\HttpException;
use App\Core\Log\Log;
use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Response;
use Throwable;

/**
 * Au-dela de maxHits() requetes comptees dans WINDOW_SECONDS pour une meme cle (le client par defaut) : 429.
 * keepsHit() choisit ce qui reste compte : tout (defaut), les reussites (inscription) ou les echecs (connexion).
 */
abstract class RateLimit implements Middleware
{
    protected const BUCKET = '';

    protected const WINDOW_SECONDS = 3600;

    public function __construct(
        private readonly RateLimiter $limiter,
        private readonly ClientIp $clientIp,
        protected readonly Config $config,
    ) {
    }

    abstract protected function maxHits(): int;

    protected function key(Request $request): string
    {
        return $this->clientIp->keyOf($request);
    }

    /** $response null : la requete a leve une exception. */
    protected function keepsHit(?Response $response): bool
    {
        return true;
    }

    public function process(Request $request, callable $next): Response
    {
        $key = $this->key($request);

        // Compte AVANT de traiter : sinon toute une rafale parallele passerait pendant la premiere requete.
        $hitId = $this->limiter->hit(static::BUCKET, $key, static::WINDOW_SECONDS);
        if ($this->limiter->count(static::BUCKET, $key, static::WINDOW_SECONDS) > $this->maxHits()) {
            $this->limiter->cancel($hitId);
            $wait = $this->limiter->secondsUntilFree(static::BUCKET, $key, static::WINDOW_SECONDS);
            Log::audit('security.rate_limit', 'client', null, 'blocked', [
                'bucket' => static::BUCKET,
                'key' => $key,
                'method' => $request->method,
                'path' => $request->path,
                'retry_after' => $wait,
            ]);
            throw new HttpException(429, 'TOO_MANY_REQUESTS', 'Too many requests, try again later',
                ['retryAfter' => $wait], null, ['Retry-After' => (string) $wait]);
        }

        try {
            $response = $next($request);
        } catch (Throwable $e) {
            if (!$this->keepsHit(null)) {
                $this->limiter->cancel($hitId);
            }
            throw $e;
        }
        if (!$this->keepsHit($response)) {
            $this->limiter->cancel($hitId);
        }
        return $response;
    }
}
