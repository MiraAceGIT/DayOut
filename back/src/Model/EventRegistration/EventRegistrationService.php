<?php
declare(strict_types=1);

namespace App\Model\EventRegistration;

use App\Core\Clock;
use App\Core\Config;
use App\Core\Log\Log;
use App\Core\Mail\Mailer;
use App\Model\Event\EventAssembler;
use App\Model\Event\EventDao;
use App\Model\Event\EventDto;
use App\Model\Event\EventException;
use App\Model\Event\EventRecord;
use App\Model\User\UserDao;
use App\Shared\SecureToken;
use PDOException;
use Throwable;

final class EventRegistrationService
{
    private const DUPLICATE_KEY = 1062;

    public function __construct(
        private readonly EventRegistrationDao $registrations,
        private readonly EventDao $events,
        private readonly EventAssembler $assembler,
        private readonly Clock $clock,
        private readonly UserDao $users,
        private readonly Mailer $mailer,
        private readonly Config $config,
    ) {
    }

    public function register(string $eventId, string $userId): EventRegistrationDto
    {
        $now = $this->clock->now();
        $event = $this->publishedEvent($eventId);
        $registration = $this->registrations->findByEventAndUser($eventId, $userId);
        EventRegistrationDomainService::checkCanRegister($event, $registration, $userId, $now);

        $qrCodeHash = SecureToken::hash(SecureToken::generate());
        try {
            if ($registration === null) {
                $id = $this->registrations->register($eventId, $userId, $qrCodeHash, $now);
            } elseif ($this->registrations->reactivate($registration->id, $qrCodeHash, $now) === 0) {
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
        $this->sendConfirmation($userId, $created->event);

        return $created;
    }

    public function unregister(string $eventId, string $userId): void
    {
        $now = $this->clock->now();
        $event = $this->publishedEvent($eventId);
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
        $row = $this->events->findPublishedById($eventId) ?? throw EventException::notFound($eventId);
        $registration = $this->registrations->findByEventAndUser($eventId, $userId);
        if ($registration === null || !$registration->status->isActive()) {
            throw EventRegistrationException::notRegistered($eventId);
        }

        return EventRegistrationMapper::toDto($registration, $this->assembler->toDto($row));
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
        $events = $this->assembler->toDtos(
            $this->events->findUnfinishedPublishedByIds(array_keys($byEvent), $this->clock->now())
        );

        return array_map(
            static fn (EventDto $event): EventRegistrationDto => EventRegistrationMapper::toDto($byEvent[$event->id], $event),
            $events,
        );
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

    private function publishedEvent(string $id): EventRecord
    {
        return EventRecord::fromRow($this->events->findPublishedById($id) ?? throw EventException::notFound($id));
    }
}
