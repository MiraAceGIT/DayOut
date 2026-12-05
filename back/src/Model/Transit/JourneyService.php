<?php
declare(strict_types=1);

namespace App\Model\Transit;

use App\Model\Event\EventService;

final class JourneyService
{
    public function __construct(
        private readonly EventService $events,
        private readonly IdfmJourneyClient $client,
    ) {
    }

    /** @throws TransitException lieu sans coordonnées, clé absente ou calculateur indisponible */
    public function toEvent(string $eventId, JourneyQuery $query): JourneyDto
    {
        $event = $this->events->findOne($eventId);
        if ($event->latitude === null || $event->longitude === null) {
            throw TransitException::unavailable('Event has no coordinates');
        }

        return $this->client->journey($query->fromLat, $query->fromLng, $event->latitude, $event->longitude);
    }
}
