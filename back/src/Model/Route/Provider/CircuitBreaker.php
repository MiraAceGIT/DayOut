<?php
declare(strict_types=1);

namespace App\Model\Route\Provider;

use App\Core\Cache\FileCache;
use App\Core\Clock;
use App\Core\ErrorKind;
use App\Core\Log\Log;
use App\Model\Route\RouteException;

/**
 * Après FAILURE_THRESHOLD pannes d'un fournisseur en WINDOW_SECONDS, on ne l'appelle plus pendant OPEN_SECONDS :
 * les visiteurs ont un 503 immédiat au lieu d'attendre le délai réseau, et le quota PRIM n'est pas gaspillé.
 */
final class CircuitBreaker
{
    private const FAILURE_THRESHOLD = 3;

    private const WINDOW_SECONDS = 60;

    private const OPEN_SECONDS = 60;

    public function __construct(
        private readonly FileCache $cache,
        private readonly Clock $clock,
    ) {
    }

    /**
     * @template T
     * @param callable(): T $call
     * @return T
     * @throws RouteException
     */
    public function call(string $provider, callable $call): mixed
    {
        $key = "circuit:$provider";
        $now = $this->clock->now()->getTimestamp();
        $state = $this->cache->get($key);
        $failures = is_array($state) ? (int) ($state['failures'] ?? 0) : 0;
        $openUntil = is_array($state) ? (int) ($state['openUntil'] ?? 0) : 0;
        if ($openUntil > $now) {
            throw RouteException::unavailable("$provider circuit open");
        }

        try {
            $result = $call();
        } catch (RouteException $e) {
            if ($e->kind === ErrorKind::Unavailable) {
                $failures++;
                $open = $failures >= self::FAILURE_THRESHOLD;
                if ($open) {
                    Log::warning('Route provider circuit opened', ['provider' => $provider, 'seconds' => self::OPEN_SECONDS]);
                }
                $this->cache->set($key, ['failures' => $open ? 0 : $failures, 'openUntil' => $open ? $now + self::OPEN_SECONDS : 0],
                    self::WINDOW_SECONDS + self::OPEN_SECONDS);
            }
            throw $e;
        }
        if ($failures > 0) {
            $this->cache->set($key, ['failures' => 0, 'openUntil' => 0], 1);
        }
        return $result;
    }
}
