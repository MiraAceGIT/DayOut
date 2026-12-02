<?php
declare(strict_types=1);

namespace App\Model\Services;

use App\Core\Clock;
use App\Core\Log\Log;
use App\Model\Dao\Event\Event;
use App\Model\Dao\Event\EventRecord;
use App\Model\Dao\PaidEventClick\PaidEventClick;
use App\Model\Dao\Registration\Registration;
use App\Model\Dto\Event\EventRegistrationsDto;
use App\Model\Dto\Event\RegistrantDto;
use App\Model\Enums\EventStatus;
use App\Model\Enums\RegistrationStatus;
use App\Model\Exceptions\EventException;
use App\Model\Policies\EventPolicy;
use DateTimeImmutable;

/** Suivi des inscrits d'un event (D5) : reserve a son createur et aux administrateurs. */
final class EventRegistrationService
{
    /** Un clic billetterie vaut une demi-participation, comme dans le score de fiabilite (`paid_click`, poids 0.5). */
    public const PARTICIPANTS_PER_CLICK = 0.5;

    public function __construct(
        private readonly Event $events,
        private readonly Registration $registrations,
        private readonly PaidEventClick $clicks,
        private readonly EventPolicy $policy,
        private readonly Clock $clock,
    ) {
    }

    /**
     * Presence (scan des QR codes) une fois l'event termine : `attended` = present, sinon absent (non scanne ou
     * `no_show`). Pas de presence pour un event annule (personne n'a pu venir) ni pour un event payant : billetterie
     * externe, on donne a la place les clics et une estimation.
     */
    public function findForEvent(int $eventId, int $userId): EventRegistrationsDto
    {
        // Le role d'abord : un participant recoit le meme 403 qu'un brouillon existe ou non a cet id.
        $this->policy->assertCanManage($userId);
        $row = $this->events->findForWriteById($eventId) ?? throw EventException::notFound($eventId);
        $event = EventRecord::fromRow($row);
        $this->policy->assertCanSeeRegistrations($event, $userId);

        $ended = new DateTimeImmutable($event->endAt) <= $this->clock->now();
        $withPresence = $ended && !$event->isPaid && $event->status !== EventStatus::Cancelled;
        $registrants = array_values(array_map(
            static fn (array $r): RegistrantDto => new RegistrantDto(
                $r['last_name'],
                $r['first_name'],
                $r['school'],
                $r['registered_at'],
                $withPresence ? ($r['status'] === RegistrationStatus::Attended->value ? RegistrantDto::PRESENT : RegistrantDto::ABSENT) : null,
            ),
            $this->registrations->findActiveForEvent($eventId),
        ));
        $clicks = $event->isPaid ? $this->clicks->countForEvent($eventId) : null;
        Log::audit('event.registrations.read', 'event', $eventId, 'success', ['user_id' => $userId]);

        return new EventRegistrationsDto(
            eventId: $event->id,
            title: $row['title'],
            status: $event->status->value,
            startAt: $event->startAt,
            endAt: $event->endAt,
            ended: $ended,
            isPaid: $event->isPaid,
            registeredCount: count($registrants),
            capacity: $row['capacity'],
            ticketClicks: $clicks,
            estimatedParticipants: $clicks === null ? null : (int) round($clicks * self::PARTICIPANTS_PER_CLICK),
            registrations: $registrants,
        );
    }
}
