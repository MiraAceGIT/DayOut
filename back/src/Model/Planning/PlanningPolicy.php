<?php
declare(strict_types=1);

namespace App\Model\Planning;

use App\Model\Event\EventDto;

final class PlanningPolicy
{
    public const MAX_EVENTS = 8;

    /**
     * @param array<string, mixed> $planning
     * @param list<string> $currentEventIds
     */
    public function assertCanAddEvent(array $planning, array $currentEventIds, EventDto $event): void
    {
        $this->assertEventOverlapsDay($planning, $event);
        $this->assertNotFull($currentEventIds);
    }

    /** @param array<string, mixed> $planning */
    public function assertEventOverlapsDay(array $planning, EventDto $event): void
    {
        if (!PlanningDay::of($planning['day'])->overlaps($event->startAt, $event->endAt)) {
            throw PlanningException::eventOutsideDay($event->id, $planning['day']);
        }
    }

    /** @param list<string> $currentEventIds */
    public function assertNotFull(array $currentEventIds): void
    {
        if (count($currentEventIds) >= self::MAX_EVENTS) {
            throw PlanningException::full(self::MAX_EVENTS);
        }
    }

    public function assertEventInPlanning(string $eventId, int $removedCount): void
    {
        if ($removedCount === 0) {
            throw PlanningException::eventNotInPlanning($eventId);
        }
    }
}
