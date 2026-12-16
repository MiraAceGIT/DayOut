<?php
declare(strict_types=1);

namespace App\Model\Weather;

use App\Core\BusinessException;
use App\Core\ErrorKind;
use Throwable;

final class WeatherException extends BusinessException
{
    public const RETRY_AFTER_SECONDS = 300;

    /** $reason reste dans les logs : il ne part jamais au client. */
    public static function unavailable(string $reason, ?Throwable $previous = null): self
    {
        return new self(ErrorKind::Unavailable, 'WEATHER_UNAVAILABLE', 'Weather forecast is temporarily unavailable',
            ['retryAfter' => self::RETRY_AFTER_SECONDS], ['reason' => $reason], $previous);
    }
}
