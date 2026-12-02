<?php
declare(strict_types=1);

namespace App\Model\DomainServices;

use App\Core\Clock;
use DateInterval;
use DateTimeImmutable;
use DateTimeZone;

final class ConfirmationTokenIssuer
{
    public const TTL = 'PT24H';

    private const FORMAT = '/^[0-9a-f]{64}$/D';

    public function __construct(private readonly Clock $clock)
    {
    }

    public function issue(): IssuedToken
    {
        $token = bin2hex(random_bytes(32));
        return new IssuedToken($token, self::hash($token), $this->clock->now()->add(new DateInterval(self::TTL)));
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function isWellFormed(string $token): bool
    {
        return preg_match(self::FORMAT, $token) === 1;
    }

    public function isExpired(string $expiresAt): bool
    {
        return new DateTimeImmutable($expiresAt, new DateTimeZone('UTC')) <= $this->clock->now();
    }
}
