<?php
declare(strict_types=1);

namespace App\Model\Transit;

use App\Core\Cache\FileCache;
use App\Model\Event\EventService;

final class TransitService
{
    private const CACHE_TTL_SECONDS = 86400;

    public function __construct(
        private readonly EventService $events,
        private readonly OverpassClient $overpass,
        private readonly FileCache $cache,
    ) {
    }

    /**
     * @return list<TransitStopDto>
     * @throws TransitException
     */
    public function nearEvent(string $eventId): array
    {
        $event = $this->events->findOne($eventId);
        if ($event->latitude === null || $event->longitude === null) {
            return [];
        }
        $key = sprintf('transit-stops:v1:%.5F,%.5F', $event->latitude, $event->longitude);
        $cached = $this->cache->get($key);
        if (is_array($cached)) {
            return array_values(array_map(static fn (mixed $stop): TransitStopDto => TransitStopDto::fromArray((array) $stop), $cached));
        }

        $stops = NearestStops::from($this->overpass->stopsAround($event->latitude, $event->longitude), $event->latitude, $event->longitude);
        $this->cache->set($key, array_map(static fn (TransitStopDto $stop): array => $stop->jsonSerialize(), $stops), self::CACHE_TTL_SECONDS);

        return $stops;
    }
}
