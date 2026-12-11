<?php
declare(strict_types=1);

namespace App\Model\EventRegistration\Attendance;

use App\Core\BusinessException;
use App\Core\ErrorKind;
use DateTimeInterface;

final class CheckInException extends BusinessException
{
    /** Code inconnu, modifie, d'un autre evenement ou d'une inscription annulee : meme reponse, rien a deviner. */
    public static function invalidToken(string $eventId): self
    {
        return new self(ErrorKind::Invalid, 'CHECK_IN_TOKEN_INVALID', 'This code is not a registration to this event',
            ['eventId' => $eventId]);
    }

    public static function alreadyCheckedIn(string $eventId, CheckInDto $checkIn): self
    {
        return new self(ErrorKind::Conflict, 'ALREADY_CHECKED_IN', 'This participant has already been checked in',
            ['eventId' => $eventId, 'checkIn' => $checkIn]);
    }

    public static function notCreator(string $eventId): self
    {
        return new self(ErrorKind::Forbidden, 'CHECK_IN_FORBIDDEN', 'Only the creator of this event can check participants in',
            ['eventId' => $eventId]);
    }

    public static function notOpen(string $eventId, CheckInWindow $window): self
    {
        return new self(ErrorKind::Conflict, 'CHECK_IN_NOT_OPEN', 'Check-in is only open on the day of the event, until it ends', [
            'eventId'  => $eventId,
            'opensAt'  => $window->opensAt->format(DateTimeInterface::ATOM),
            'closesAt' => $window->closesAt->format(DateTimeInterface::ATOM),
        ]);
    }
}
