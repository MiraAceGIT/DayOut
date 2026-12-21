<?php
declare(strict_types=1);

namespace App\Model\EventRegistration\Reliability;

use App\Core\BusinessException;
use App\Core\ErrorKind;
use DateTimeImmutable;
use DateTimeInterface;

final class ReliabilityException extends BusinessException
{
    /** @param DateTimeImmutable|null $until null : score sous 30 sans date de fin connue (le recalcul la pose) */
    public static function paused(?DateTimeImmutable $until): self
    {
        return new self(ErrorKind::Forbidden, 'RELIABILITY_PAUSED', 'Free registrations are paused for this account',
            ['pausedUntil' => $until?->format(DateTimeInterface::ATOM)]);
    }

    public static function userNotFound(string $userId): self
    {
        return new self(ErrorKind::NotFound, 'USER_NOT_FOUND', 'User not found', ['id' => $userId]);
    }

    public static function absenceNotFound(string $registrationId): self
    {
        return new self(ErrorKind::NotFound, 'ABSENCE_NOT_FOUND', 'No absence recorded for this registration', ['registrationId' => $registrationId]);
    }

    public static function alreadyCorrected(string $registrationId): self
    {
        return new self(ErrorKind::Conflict, 'ABSENCE_ALREADY_CORRECTED', 'This absence has already been corrected', ['registrationId' => $registrationId]);
    }
}
