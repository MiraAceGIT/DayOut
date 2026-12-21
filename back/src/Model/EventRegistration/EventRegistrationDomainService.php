<?php
declare(strict_types=1);

namespace App\Model\EventRegistration;

use App\Model\Event\EventDto;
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

    /**
     * Presence relevee (scan des QR codes, SCRUM-74) : une fois l'evenement termine, s'il est gratuit et n'a pas
     * ete annule. Un evenement payant passe par une billetterie externe : pas d'inscription ni de scan sur DayOut.
     */
    public static function isPresenceRecorded(EventDto $event, DateTimeImmutable $now): bool
    {
        return !$event->isPaid() && $event->status !== 'cancelled' && new DateTimeImmutable($event->endAt) <= $now;
    }

    /**
     * Apres l'evenement : present s'il a ete scanne, absent sinon (non scanne ou no_show).
     * @return RegistrantDto::PRESENT|RegistrantDto::ABSENT
     */
    public static function presenceOf(EventRegistrationStatus $status): string
    {
        return $status === EventRegistrationStatus::Attended ? RegistrantDto::PRESENT : RegistrantDto::ABSENT;
    }

    private static function hasStarted(EventRecord $event, DateTimeImmutable $now): bool
    {
        return new DateTimeImmutable($event->startAt) <= $now;
    }
}
