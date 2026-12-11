<?php
declare(strict_types=1);

namespace App\Model\EventRegistration\Attendance;

use App\Core\Clock;
use App\Core\Log\Log;
use App\Model\Event\EventService;
use App\Model\EventRegistration\EventRegistrationDao;
use App\Model\EventRegistration\EventRegistrationRecord;
use App\Model\User\UserService;
use DateTimeInterface;

/** Validation d'une entree par le createur, a partir du code lu dans le QR code du participant. */
final class CheckInService
{
    public function __construct(
        private readonly EventRegistrationDao $registrations,
        private readonly EventService $events,
        private readonly UserService $users,
        private readonly Clock $clock,
    ) {
    }

    public function checkIn(string $eventId, CheckInCreateDto $dto, string $userId): CheckInDto
    {
        $now = $this->clock->now();
        CheckInDomainService::checkCanCheckIn($this->events->findPublishedRecord($eventId), $userId, $now);

        $registration = $this->registrations->findByEventAndCheckInToken($eventId, $dto->token)
            ?? throw CheckInException::invalidToken($eventId);
        // Mise a jour conditionnelle : deux scans simultanes du meme code n'en valident qu'un.
        if (!CheckInDomainService::isFirstEntry($registration)
            || $this->registrations->checkIn($registration->id, $now) === 0) {
            throw $this->alreadyCheckedIn($eventId, $dto->token);
        }
        Log::audit('registration.check_in', 'registration', $registration->id, 'success',
            ['event_id' => $eventId, 'user_id' => $userId, 'participant_id' => $registration->userId]);

        return $this->toDto($registration, $now->format(DateTimeInterface::ATOM));
    }

    /** Relu apres l'echec : l'heure affichee est celle du scan qui a gagne. */
    private function alreadyCheckedIn(string $eventId, string $token): CheckInException
    {
        $registration = $this->registrations->findByEventAndCheckInToken($eventId, $token);
        if ($registration === null || $registration->checkedInAt === null) {
            return CheckInException::invalidToken($eventId);
        }
        return CheckInException::alreadyCheckedIn($eventId, $this->toDto($registration, $registration->checkedInAt));
    }

    private function toDto(EventRegistrationRecord $registration, string $checkedInAt): CheckInDto
    {
        $identity = $this->users->findIdentity($registration->userId)
            ?? throw CheckInException::invalidToken($registration->eventId);

        return new CheckInDto(
            registrationId: $registration->id,
            checkedInAt:    $checkedInAt,
            participant:    new CheckInParticipantDto($identity['first_name'], $identity['last_name'], $identity['school']),
        );
    }
}
