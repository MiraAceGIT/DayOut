<?php
declare(strict_types=1);

namespace App\Model\Event;

use App\Core\BusinessException;
use App\Core\ErrorKind;

final class EventException extends BusinessException
{
    public static function notFound(string $id): self
    {
        return new self(ErrorKind::NotFound, 'EVENT_NOT_FOUND', 'Event not found', ['id' => $id]);
    }

    public static function notOwner(string $id): self
    {
        return new self(ErrorKind::Forbidden, 'EVENT_FORBIDDEN', 'Only the creator of this event can change it', ['id' => $id]);
    }

    public static function registrantsForbidden(string $id): self
    {
        return new self(ErrorKind::Forbidden, 'EVENT_FORBIDDEN', 'Only the creator of this event can see its registrants', ['id' => $id]);
    }

    public static function creatorRequired(): self
    {
        return new self(ErrorKind::Forbidden, 'CREATOR_REQUIRED', 'Only approved creators can manage events');
    }

    public static function invalidStatus(string $id, string $status, string $action): self
    {
        return new self(ErrorKind::Conflict, 'EVENT_INVALID_STATUS', "Cannot $action an event that is $status",
            // `currentStatus` et non `status` : membre reserve du problem+json (statut HTTP).
            ['id' => $id, 'currentStatus' => $status, 'action' => $action]);
    }

    public static function ended(string $id, string $action): self
    {
        return new self(ErrorKind::Conflict, 'EVENT_ENDED', "Cannot $action an event that has already ended", ['id' => $id, 'action' => $action]);
    }

    /** @param list<string> $fields */
    public static function fieldsLocked(string $id, array $fields, string $reason): self
    {
        return new self(ErrorKind::Conflict, 'EVENT_FIELDS_LOCKED', "These fields can no longer be changed: $reason",
            ['id' => $id, 'fields' => $fields]);
    }
}
