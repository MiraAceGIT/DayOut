<?php
declare(strict_types=1);

namespace App\Model\Dto\Event;

use JsonSerializable;

/**
 * Suivi des inscrits d'un event pour son createur : compteur « X inscrits / Y places », liste, et pour un event
 * payant les clics billetterie et les participants estimes (la presence n'y est pas scannee).
 */
final readonly class EventRegistrationsDto implements JsonSerializable
{
    /** @param list<RegistrantDto> $registrations */
    public function __construct(
        public int $eventId,
        public string $title,
        public string $status,
        public string $startAt,
        public string $endAt,
        public bool $ended,
        public bool $isPaid,
        public int $registeredCount,
        public ?int $capacity,
        public ?int $ticketClicks,
        public ?int $estimatedParticipants,
        public array $registrations,
    ) {
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'event_id'               => $this->eventId,
            'title'                  => $this->title,
            'status'                 => $this->status,
            'start_at'               => $this->startAt,
            'end_at'                 => $this->endAt,
            'ended'                  => $this->ended,
            'is_paid'                => $this->isPaid,
            'registered_count'       => $this->registeredCount,
            'capacity'               => $this->capacity,
            'ticket_clicks'          => $this->ticketClicks,
            'estimated_participants' => $this->estimatedParticipants,
            'registrations'          => $this->registrations,
        ];
    }
}
