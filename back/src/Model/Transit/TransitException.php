<?php
declare(strict_types=1);

namespace App\Model\Transit;

use App\Core\BusinessException;
use App\Core\ErrorKind;
use Throwable;

final class TransitException extends BusinessException
{
    public static function unavailable(string $reason, ?Throwable $previous = null): self
    {
        return new self(ErrorKind::Unavailable, 'TRANSIT_UNAVAILABLE', 'Nearby stops are temporarily unavailable',
            [], ['reason' => $reason], $previous);
    }
}
