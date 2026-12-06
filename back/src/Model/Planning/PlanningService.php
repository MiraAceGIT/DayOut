<?php
declare(strict_types=1);

namespace App\Model\Planning;

use App\Core\Log\Log;
use App\Model\Common\PageDto;
use App\Model\Common\PageRequest;
use App\Model\Event\EventDto;
use App\Model\Event\EventService;
use App\Model\Route\TravelMode;
use App\Model\Route\TravelTime\CrowFlyTravelTimer;
use App\Model\Route\TravelTime\RoutedTravelTimer;

final class PlanningService
{
    /** Borne aussi le nombre d'appels au calculateur d'itineraire pour findLegs(). */
    public const MAX_EVENTS = 8;

    public function __construct(
        private readonly PlanningDao $plannings,
        private readonly PlanningEventDao $planningEvents,
        private readonly EventService $events,
        private readonly CrowFlyTravelTimer $estimate,
        private readonly RoutedTravelTimer $routed,
    ) {
    }

    /** @return PageDto<PlanningSummaryDto> */
    public function findMany(string $userId, PageRequest $page): PageDto
    {
        [$rows, $total] = $this->plannings->findManyOwned($userId, $page);

        return PageDto::of(PlanningMapper::toSummaryDtos($rows), $page, $total);
    }

    /** Trajets estimes a vol d'oiseau : reponse immediate, sans appel externe. */
    public function findOne(string $id, string $userId): PlanningDto
    {
        return $this->detail($this->owned($id, $userId));
    }

    /**
     * Trajets par le calculateur d'itineraire (OSRM, PRIM), estimation pour ceux qu'il ne sait pas calculer.
     * @return list<PlanningLegDto>
     */
    public function findLegs(string $id, string $userId): array
    {
        $planning = $this->owned($id, $userId);

        return PlanningSchedule::legs($this->eventsOf($planning['id']), TravelMode::from($planning['travel_mode']), $this->routed);
    }

    public function create(PlanningCreateDto $dto, string $userId): PlanningDto
    {
        $id = $this->plannings->create(PlanningMapper::toRow($dto), ['user_id' => $userId]);
        Log::audit('planning.create', 'planning', $id, 'success', ['user_id' => $userId]);

        return $this->findOne($id, $userId);
    }

    public function update(string $id, PlanningUpdateDto $dto, string $userId): PlanningDto
    {
        $this->owned($id, $userId);
        $this->plannings->updateById($id, PlanningMapper::toUpdateRow($dto));
        Log::audit('planning.update', 'planning', $id, 'success', ['user_id' => $userId, 'fields' => $dto->provided]);

        return $this->findOne($id, $userId);
    }

    public function delete(string $id, string $userId): void
    {
        if ($this->plannings->deleteOwned($id, $userId) === 0) {
            throw PlanningException::notFound($id);
        }
        Log::audit('planning.delete', 'planning', $id, 'success', ['user_id' => $userId]);
    }

    /** Idempotent : un evenement deja present renvoie le planning tel quel. */
    public function addEvent(string $id, string $eventId, string $userId): PlanningDto
    {
        $planning = $this->owned($id, $userId);
        $eventIds = $this->planningEvents->eventIds($id);
        if (in_array($eventId, $eventIds, true)) {
            return $this->detail($planning);
        }

        $event = $this->events->findOne($eventId);
        if (!PlanningDay::of($planning['day'])->overlaps($event->startAt, $event->endAt)) {
            throw PlanningException::eventOutsideDay($eventId, $planning['day']);
        }
        if (count($eventIds) >= self::MAX_EVENTS) {
            throw PlanningException::full(self::MAX_EVENTS);
        }
        $this->planningEvents->add($id, $eventId);
        Log::audit('planning.event_add', 'planning', $id, 'success', ['user_id' => $userId, 'event_id' => $eventId]);

        return $this->detail($planning);
    }

    public function removeEvent(string $id, string $eventId, string $userId): PlanningDto
    {
        $planning = $this->owned($id, $userId);
        if ($this->planningEvents->remove($id, $eventId) === 0) {
            throw PlanningException::eventNotInPlanning($eventId);
        }
        Log::audit('planning.event_remove', 'planning', $id, 'success', ['user_id' => $userId, 'event_id' => $eventId]);

        return $this->detail($planning);
    }

    /** @return array<string, mixed> */
    private function owned(string $id, string $userId): array
    {
        return $this->plannings->findOwned($id, $userId) ?? throw PlanningException::notFound($id);
    }

    /** @param array<string, mixed> $planning */
    private function detail(array $planning): PlanningDto
    {
        $mode = TravelMode::from($planning['travel_mode']);
        $events = $this->eventsOf($planning['id']);

        return new PlanningDto($planning['id'], $planning['name'], $planning['day'], $mode, $events,
            PlanningSchedule::legs($events, $mode, $this->estimate));
    }

    /** @return list<EventDto> */
    private function eventsOf(string $planningId): array
    {
        return PlanningSchedule::chronological($this->events->findManyListed($this->planningEvents->eventIds($planningId)));
    }
}
