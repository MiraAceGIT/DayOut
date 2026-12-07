<?php
declare(strict_types=1);

namespace App\Model\EventRegistration;

use App\Model\Event\EventRecord;
use DateTimeImmutable;

final class EventRegistrationDomainService
{
    public static function checkCanRegister(
        EventRecord $event,
        ?EventRegistrationRecord $registration,
        string $userId,
        DateTimeImmutable $now,
    ): void {
        if ($event->creatorId === $userId) {
            throw EventRegistrationException::ownEvent($event->id);
        }
        if (self::hasStarted($event, $now)) {
            throw EventRegistrationException::eventStarted($event->id);
        }
        if ($registration?->status->isActive()) {
            throw EventRegistrationException::alreadyRegistered($event->id);
        }
    }

    public static function checkCanUnregister(
        EventRecord $event,
        ?EventRegistrationRecord $registration,
        DateTimeImmutable $now,
    ): EventRegistrationRecord {
        if ($registration === null || !$registration->status->isActive()) {
            throw EventRegistrationException::notRegistered($event->id);
        }
        if (self::hasStarted($event, $now)) {
            throw EventRegistrationException::eventStarted($event->id);
        }
        return $registration;
    }

    private static function hasStarted(EventRecord $event, DateTimeImmutable $now): bool
    {
        return new DateTimeImmutable($event->startAt) <= $now;
    }
}
