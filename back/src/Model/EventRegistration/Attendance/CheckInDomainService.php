<?php
declare(strict_types=1);

namespace App\Model\EventRegistration\Attendance;

use App\Model\Event\EventRecord;
use App\Model\EventRegistration\EventRegistrationRecord;
use App\Model\EventRegistration\EventRegistrationStatus;
use DateTimeImmutable;

final class CheckInDomainService
{
    /** Createur d'abord : personne d'autre ne peut tester des codes. L'admin non plus, il n'est pas a l'entree. */
    public static function checkCanCheckIn(EventRecord $event, string $userId, DateTimeImmutable $now): void
    {
        if ($event->creatorId !== $userId) {
            throw CheckInException::notCreator($event->id);
        }
        $window = CheckInWindow::of($event);
        if (!$window->isOpenAt($now)) {
            throw CheckInException::notOpen($event->id, $window);
        }
    }

    /** true : entree a valider ; false : deja validee ; exception : inscription annulee ou deja close. */
    public static function isFirstEntry(EventRegistrationRecord $registration): bool
    {
        return match ($registration->status) {
            EventRegistrationStatus::Registered => true,
            EventRegistrationStatus::Attended   => false,
            default                             => throw CheckInException::invalidToken($registration->eventId),
        };
    }
}
