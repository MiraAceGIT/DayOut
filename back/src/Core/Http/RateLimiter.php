<?php
declare(strict_types=1);

namespace App\Core\Http;

use App\Core\Clock;
use App\Core\Config;
use App\Core\Orm\Connection;
use App\Shared\Uuid7;
use DateInterval;
use DateTimeImmutable;
use DateTimeZone;

/** Cle stockee en HMAC (RATE_LIMIT_SECRET) : un simple SHA-256 d'une IPv4 se renverse par force brute. */
final class RateLimiter
{
    private const TABLE = 'rate_limit_hits';

    public function __construct(
        private readonly Connection $connection,
        private readonly Clock $clock,
        private readonly Config $config,
    ) {
    }

    public function hit(string $bucket, string $key, int $windowSeconds): string
    {
        $id = Uuid7::generate();
        $this->connection->table(self::TABLE)->insert(['id' => $id, 'bucket' => $bucket, 'key_hash' => $this->hash($key), 'hit_at' => $this->clock->now()]);
        $this->connection->table(self::TABLE)->where('bucket', $bucket)->where('hit_at', '<=', $this->windowStart($windowSeconds))->delete();
        return $id;
    }

    public function count(string $bucket, string $key, int $windowSeconds): int
    {
        return $this->connection->table(self::TABLE)
            ->where('bucket', $bucket)
            ->where('key_hash', $this->hash($key))
            ->where('hit_at', '>', $this->windowStart($windowSeconds))
            ->count();
    }

    public function secondsUntilFree(string $bucket, string $key, int $windowSeconds): int
    {
        $oldest = $this->connection->table(self::TABLE)
            ->where('bucket', $bucket)
            ->where('key_hash', $this->hash($key))
            ->where('hit_at', '>', $this->windowStart($windowSeconds))
            ->orderBy('hit_at')
            ->value('hit_at');
        if ($oldest === null) {
            return 1;
        }
        $freeAt = (new DateTimeImmutable((string) $oldest, new DateTimeZone('UTC')))->getTimestamp() + $windowSeconds;
        return max(1, $freeAt - $this->clock->now()->getTimestamp());
    }

    public function cancel(string $hitId): void
    {
        $this->connection->table(self::TABLE)->where('id', $hitId)->delete();
    }

    private function hash(string $key): string
    {
        return hash_hmac('sha256', $key, $this->config->rateLimitSecret);
    }

    private function windowStart(int $windowSeconds): DateTimeImmutable
    {
        return $this->clock->now()->sub(new DateInterval('PT' . $windowSeconds . 'S'));
    }
}
