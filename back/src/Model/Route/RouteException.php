<?php
declare(strict_types=1);

namespace App\Model\Route;

use App\Core\BusinessException;
use App\Core\ErrorKind;
use Throwable;

final class RouteException extends BusinessException
{
    public const RETRY_AFTER_SECONDS = 60;

    public static function locationMissing(string $eventId): self
    {
        return new self(ErrorKind::Invalid, 'EVENT_LOCATION_MISSING', 'The event has no coordinates to route to', ['id' => $eventId]);
    }

    public static function notFound(): self
    {
        return new self(ErrorKind::NotFound, 'ROUTE_NOT_FOUND', 'No route found between these points');
    }

    /** $reason reste dans les logs : il ne part jamais au client. */
    public static function unavailable(string $reason, ?Throwable $previous = null): self
    {
        return new self(ErrorKind::Unavailable, 'ROUTE_UNAVAILABLE', 'Route planning is temporarily unavailable',
            ['retryAfter' => self::RETRY_AFTER_SECONDS], ['reason' => $reason], $previous);
    }
}
