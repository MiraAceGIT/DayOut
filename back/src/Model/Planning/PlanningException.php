<?php
declare(strict_types=1);

namespace App\Model\Planning;

use App\Core\BusinessException;
use App\Core\ErrorKind;

final class PlanningException extends BusinessException
{
    /** Aussi pour le planning d'un autre : son existence n'est pas revelee. */
    public static function notFound(string $id): self
    {
        return new self(ErrorKind::NotFound, 'PLANNING_NOT_FOUND', 'Planning not found', ['id' => $id]);
    }

    public static function eventNotInPlanning(string $eventId): self
    {
        return new self(ErrorKind::NotFound, 'PLANNING_EVENT_NOT_FOUND', 'This event is not in the planning', ['eventId' => $eventId]);
    }

    public static function eventOutsideDay(string $eventId, string $day): self
    {
        return new self(ErrorKind::Invalid, 'PLANNING_EVENT_OUTSIDE_DAY', 'The event does not take place on the planning day',
            ['eventId' => $eventId, 'day' => $day]);
    }

    public static function full(int $max): self
    {
        return new self(ErrorKind::Conflict, 'PLANNING_FULL', "A planning holds at most $max events", ['max' => $max]);
    }
}
