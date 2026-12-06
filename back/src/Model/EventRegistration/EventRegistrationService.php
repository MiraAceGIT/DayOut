<?php
declare(strict_types=1);

namespace App\Model\EventRegistration;

use App\Core\Clock;
use App\Core\Log\Log;
use App\Model\Event\EventAssembler;
use App\Model\Event\EventDao;
use App\Model\Event\EventDto;
use App\Model\Event\EventException;
use App\Model\Event\EventRecord;
use App\Shared\SecureToken;
use PDOException;

final class EventRegistrationService
{
    private const DUPLICATE_KEY = 1062;

    public function __construct(
        private readonly EventRegistrationDao $registrations,
        private readonly EventDao $events,
        private readonly EventAssembler $assembler,
        private readonly Clock $clock,
    ) {
    }

    public function register(string $eventId, string $userId): EventRegistrationDto
    {
        $now = $this->clock->now();
        $event = $this->publishedEvent($eventId);
        $registration = $this->registrations->findByEventAndUser($eventId, $userId);
        EventRegistrationPolicy::assertCanRegister($event, $registration, $userId, $now);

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

        return $this->findMine($eventId, $userId);
    }

    public function unregister(string $eventId, string $userId): void
    {
        $now = $this->clock->now();
        $event = $this->publishedEvent($eventId);
        $registration = EventRegistrationPolicy::assertCanUnregister(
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

    private function publishedEvent(string $id): EventRecord
    {
        return EventRecord::fromRow($this->events->findPublishedById($id) ?? throw EventException::notFound($id));
    }
}
