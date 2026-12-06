<?php
declare(strict_types=1);

namespace App\Model\EventRegistration;

use App\Core\BusinessException;
use App\Core\ErrorKind;

final class EventRegistrationException extends BusinessException
{
    public static function notRegistered(string $eventId): self
    {
        return new self(ErrorKind::NotFound, 'REGISTRATION_NOT_FOUND', 'You are not registered to this event', ['eventId' => $eventId]);
    }

    public static function alreadyRegistered(string $eventId): self
    {
        return new self(ErrorKind::Conflict, 'ALREADY_REGISTERED', 'You are already registered to this event', ['eventId' => $eventId]);
    }

    public static function eventStarted(string $eventId): self
    {
        return new self(ErrorKind::Conflict, 'EVENT_STARTED', 'This event has already started', ['eventId' => $eventId]);
    }

    public static function ownEvent(string $eventId): self
    {
        return new self(ErrorKind::Forbidden, 'OWN_EVENT', 'You cannot register to your own event', ['eventId' => $eventId]);
    }
}
