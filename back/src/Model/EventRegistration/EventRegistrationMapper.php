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
            checkInToken: $registration->checkInToken,
            event:        $event,
        );
    }
}
