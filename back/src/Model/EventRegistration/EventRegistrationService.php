<?php
declare(strict_types=1);

namespace App\Model\EventRegistration;

use App\Core\Clock;
use App\Core\Config;
use App\Core\Log\Log;
use App\Core\Mail\Mailer;
use App\Core\Orm\Connection;
use App\Model\Event\EventDto;
use App\Model\Event\EventService;
use App\Model\EventRegistration\Reliability\ReliabilityDomainService;
use App\Model\EventRegistration\Reliability\ReliabilityService;
use App\Model\User\UserService;
use App\Shared\SecureToken;
use DateTimeImmutable;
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
        private readonly ReliabilityService $reliability,
        private readonly Connection $connection,
    ) {
    }

    public function register(string $eventId, string $userId): EventRegistrationDto
    {
        $now = $this->clock->now();
        $event = $this->events->findPublishedRecord($eventId);
        $registration = $this->registrations->findByEventAndUser($eventId, $userId);
        EventRegistrationDomainService::checkCanRegister($event, $registration, $userId, $now);
        // Score de fiabilite (D14) : seuls les evenements gratuits comptent ; les payants sont refuses par la base.
        if (!$event->isPaid) {
            $this->reliability->refresh($userId);
        }

        $qrCodeHash = SecureToken::hash(SecureToken::generate());
        try {
            // Le membre reste verrouille de la verification de sa suspension jusqu'a l'ecriture.
            $id = $this->connection->transaction(function () use ($event, $eventId, $userId, $registration, $qrCodeHash, $now): string {
                if (!$event->isPaid) {
                    $this->reliability->assertCanRegister($userId);
                }
                if ($registration === null) {
                    return $this->registrations->register($eventId, $userId, $qrCodeHash, $now);
                }
                if ($this->registrations->reactivate($registration->id, $qrCodeHash, $now) === 0) {
                    throw EventRegistrationException::alreadyRegistered($eventId);
                }
                return $registration->id;
            });
        } catch (PDOException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === self::DUPLICATE_KEY) {
                throw EventRegistrationException::alreadyRegistered($eventId);
            }
            throw $e;
        }
        Log::audit('registration.create', 'registration', $id, 'success',
            ['event_id' => $eventId, 'user_id' => $userId, 'reactivated' => $registration !== null]);

        $created = $this->findMine($eventId, $userId);
        $this->sendConfirmation($userId, $created->event);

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
        if (!$event->isPaid && ReliabilityDomainService::isLateCancellation(new DateTimeImmutable($event->startAt), $now)) {
            $this->reliability->recordLateCancellation($userId, $eventId);
        }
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

    /**
     * Suivi des inscrits (SCRUM-77) : createur valide de l'evenement ou admin (EventPolicy::assertCanSeeRegistrants),
     * presence de chaque inscrit une fois l'evenement termine.
     */
    public function findForEvent(string $eventId, string $userId): EventRegistrantsDto
    {
        $event = $this->events->findForRegistrants($eventId, $userId);
        $withPresence = EventRegistrationDomainService::isPresenceRecorded($event, $this->clock->now());
        $rows = $this->registrations->findActiveRegistrantsByEvent($eventId);
        $reliability = $this->reliability->levelsAndScoresOf(array_values(array_unique(array_column($rows, 'user_id'))));
        $items = array_map(
            static fn (array $row): RegistrantDto =>
                EventRegistrationMapper::toRegistrantDto($row, $withPresence, $reliability[$row['user_id']] ?? null),
            $rows,
        );
        Log::audit('registration.list', 'event', $eventId, 'success', ['user_id' => $userId, 'count' => count($items)]);

        return new EventRegistrantsDto($event, $withPresence, $items);
    }

    private function sendConfirmation(string $userId, EventDto $event): void
    {
        try {
            $user = $this->users->findContact($userId);
            if ($user !== null) {
                $this->mailer->send($user['email'], EventRegistrationMail::subject($event),
                    EventRegistrationMail::body($user['first_name'], $event, $this->config->frontUrl));
            }
        } catch (Throwable $e) {
            Log::error('Registration confirmation mail failed', ['exception' => $e, 'event_id' => $event->id]);
        }
    }
}
