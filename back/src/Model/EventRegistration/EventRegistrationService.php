<?php
declare(strict_types=1);

namespace App\Model\EventRegistration;

use App\Core\Clock;
use App\Core\Config;
use App\Core\Log\Log;
use App\Core\Mail\Mailer;
use App\Model\Event\EventDto;
use App\Model\Event\EventService;
use App\Model\EventRegistration\Attendance\AttendanceClosureService;
use App\Model\EventRegistration\Attendance\CheckInQrCode;
use App\Model\EventRegistration\Attendance\CheckInToken;
use App\Model\User\UserService;
use PDOException;
use Throwable;

final class EventRegistrationService
{
    private const DUPLICATE_KEY = 1062;

    public function __construct(
        private readonly EventRegistrationDao $registrations,
        private readonly EventService $events,
        private readonly Clock $clock,
        private readonly UserService $users,
        private readonly Mailer $mailer,
        private readonly Config $config,
        private readonly AttendanceClosureService $attendance,
    ) {
    }

    public function register(string $eventId, string $userId): EventRegistrationDto
    {
        // La base verifie le score de fiabilite a l'inscription : les absences passees doivent y etre a jour.
        $this->attendance->closeEndedEvents();
        $now = $this->clock->now();
        $event = $this->events->findPublishedRecord($eventId);
        $registration = $this->registrations->findByEventAndUser($eventId, $userId);
        EventRegistrationDomainService::checkCanRegister($event, $registration, $userId, $now);

        $checkInToken = CheckInToken::generate();
        try {
            if ($registration === null) {
                $id = $this->registrations->register($eventId, $userId, $checkInToken, $now);
            } elseif ($this->registrations->reactivate($registration->id, $checkInToken, $now) === 0) {
                throw EventRegistrationException::alreadyRegistered($eventId);
            } else {
                $id = $registration->id;
            }
        } catch (PDOException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === self::DUPLICATE_KEY) {
                throw EventRegistrationException::alreadyRegistered($eventId);
            }
            throw $e;
        }
        Log::audit('registration.create', 'registration', $id, 'success',
            ['event_id' => $eventId, 'user_id' => $userId, 'reactivated' => $registration !== null]);

        $created = $this->findMine($eventId, $userId);
        $this->sendConfirmation($userId, $created);

        return $created;
    }

    public function unregister(string $eventId, string $userId): void
    {
        $now = $this->clock->now();
        $event = $this->events->findPublishedRecord($eventId);
        $registration = EventRegistrationDomainService::checkCanUnregister(
            $event,
            $this->registrations->findByEventAndUser($eventId, $userId),
            $now,
        );
        if ($this->registrations->cancel($registration->id, $now) === 0) {
            throw EventRegistrationException::notRegistered($eventId);
        }
        Log::audit('registration.cancel', 'registration', $registration->id, 'success',
            ['event_id' => $eventId, 'user_id' => $userId]);
    }

    public function findMine(string $eventId, string $userId): EventRegistrationDto
    {
        $event = $this->events->findOne($eventId);
        $registration = $this->registrations->findByEventAndUser($eventId, $userId);
        if ($registration === null || !$registration->status->isActive()) {
            throw EventRegistrationException::notRegistered($eventId);
        }

        return EventRegistrationMapper::toDto($registration, $event);
    }

    public function findUpcoming(string $userId): array
    {
        $this->attendance->closeEndedEvents();
        $byEvent = [];
        foreach ($this->registrations->findActiveByUser($userId) as $registration) {
            $byEvent[$registration->eventId] = $registration;
        }
        if ($byEvent === []) {
            return [];
        }
        $events = $this->events->findUnfinishedPublished(array_keys($byEvent), $this->clock->now());

        return array_map(
            static fn (EventDto $event): EventRegistrationDto => EventRegistrationMapper::toDto($byEvent[$event->id], $event),
            $events,
        );
    }

    private function sendConfirmation(string $userId, EventRegistrationDto $registration): void
    {
        try {
            $user = $this->users->findContact($userId);
            if ($user !== null) {
                $this->mailer->send(EventRegistrationMail::message($user['email'], $user['first_name'], $registration->event,
                    $registration->checkInToken, $this->config->frontUrl, $this->qrCodeImage($registration)));
            }
        } catch (Throwable $e) {
            Log::error('Registration confirmation mail failed', ['exception' => $e, 'event_id' => $registration->event->id]);
        }
    }

    /** Sans image (GD absent...), le mail part quand meme : le code d'entree y est aussi en texte. */
    private function qrCodeImage(EventRegistrationDto $registration): ?string
    {
        try {
            return CheckInQrCode::png($registration->checkInToken);
        } catch (Throwable $e) {
            Log::warning('Check-in QR code image failed, mail sent without it', ['exception' => $e, 'event_id' => $registration->event->id]);
            return null;
        }
    }
}
