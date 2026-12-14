<?php
declare(strict_types=1);

namespace App\Model\Event;

use App\Core\Clock;
use App\Core\Log\Log;
use App\Core\Validation\ValidationException;

final class PaidEventClickService
{
    public function __construct(
        private readonly PaidEventClickDao $clicks,
        private readonly EventDao $events,
        private readonly Clock $clock,
    ) {
    }

    public function recordClick(string $eventId, string $userId): PaidEventClickStatsDto
    {
        $row = $this->events->findPublishedById($eventId) ?? throw EventException::notFound($eventId);
        $event = EventRecord::fromRow($row);

        if (!$event->isPaid) {
            throw ValidationException::field('eventId', 'Ticket clicks are only tracked for paid events');
        }

        $created = $this->clicks->recordUniqueClick($eventId, $userId, $this->clock->now());
        if ($created) {
            Log::audit('event.ticket_click', 'event', $eventId, 'success', ['user_id' => $userId]);
        }

        $uniqueClicks = $this->clicks->countUniqueByEventId($eventId);

        return PaidEventClickStatsDto::fromClicks($eventId, $uniqueClicks, $created);
    }

    public function uniqueClicksCount(string $eventId): int
    {
        return $this->clicks->countUniqueByEventId($eventId);
    }

    public function participationsEstimees(string $eventId): float
    {
        return round($this->clicks->countUniqueByEventId($eventId) * PaidEventClickStatsDto::WEIGHT_PER_CLICK, 1);
    }

    /**
     * @param list<string> $eventIds
     * @return array<string, array{clicks: int, participationsEstimees: float}>
     */
    public function statsByEventIds(array $eventIds): array
    {
        $counts = $this->clicks->countUniqueByEventIds($eventIds);
        $stats = [];

        foreach ($eventIds as $eventId) {
            $clicks = $counts[$eventId] ?? 0;
            $stats[$eventId] = [
                'clicks'                 => $clicks,
                'participationsEstimees' => round($clicks * PaidEventClickStatsDto::WEIGHT_PER_CLICK, 1),
            ];
        }

        return $stats;
    }
}
