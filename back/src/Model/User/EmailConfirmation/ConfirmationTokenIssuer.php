<?php
declare(strict_types=1);

namespace App\Model\User\EmailConfirmation;

use App\Core\Clock;
use App\Shared\SecureToken;
use DateInterval;
use DateTimeImmutable;
use DateTimeZone;

final class ConfirmationTokenIssuer
{
    public const TTL = 'PT24H';

    public function __construct(private readonly Clock $clock)
    {
    }

    public function issue(): IssuedToken
    {
        $token = SecureToken::generate();
        return new IssuedToken($token, SecureToken::hash($token), $this->clock->now()->add(new DateInterval(self::TTL)));
    }

    public static function hash(string $token): string
    {
        return SecureToken::hash($token);
    }

    public static function isWellFormed(string $token): bool
    {
        return SecureToken::isWellFormed($token);
    }

    public function isExpired(string $expiresAt): bool
    {
        return new DateTimeImmutable($expiresAt, new DateTimeZone('UTC')) <= $this->clock->now();
    }
}
