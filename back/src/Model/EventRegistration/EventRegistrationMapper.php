<?php
declare(strict_types=1);

namespace App\Model\EventRegistration;

use App\Model\Event\EventDto;

final class EventRegistrationMapper
{
    public static function toDto(EventRegistrationRecord $registration, EventDto $event): EventRegistrationDto
    {
        return new EventRegistrationDto(
            id:           $registration->id,
            status:       $registration->status->value,
            registeredAt: $registration->registeredAt,
            event:        $event,
        );
    }

    /** Ligne de EventRegistrationDao::findActiveRegistrantsByEvent. */
    public static function toRegistrantDto(array $row): RegistrantDto
    {
        return new RegistrantDto(
            id:           $row['id'],
            firstName:    $row['first_name'],
            lastName:     $row['last_name'],
            school:       $row['school_name'],
            status:       $row['status'],
            registeredAt: $row['registered_at'],
        );
    }
}
