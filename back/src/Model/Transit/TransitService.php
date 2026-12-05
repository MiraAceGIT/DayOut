<?php
declare(strict_types=1);

namespace App\Model\Transit;

use App\Core\Cache\FileCache;
use App\Core\Log\Log;
use App\Model\Event\EventService;

/**
 * Service d'arrêts de transport.
 * Ordre : API IDFM (si clé), référentiel IDFM importé en base, puis Overpass.
 */
final class TransitService
{
    private const CACHE_TTL_SECONDS = 86400;

    /** @var list<TransitStopProvider> */
    private array $providers;

    public function __construct(
        private readonly EventService $events,
        private readonly FileCache $cache,
        ?IdfmClient $idfm = null,
        ?LocalStopProvider $local = null,
        ?OverpassClient $overpass = null,
    ) {
        $this->providers = array_values(array_filter([$idfm, $local, $overpass]));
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
        $key = sprintf('transit-stops:v2:%.5F,%.5F', $event->latitude, $event->longitude);
        $cached = $this->cache->get($key);
        if (is_array($cached)) {
            return array_values(array_map(static fn (mixed $stop): TransitStopDto => TransitStopDto::fromArray((array) $stop), $cached));
        }

        $rawStops = $this->fetchFromProviders($event->latitude, $event->longitude);
        $stops = NearestStops::from($rawStops, $event->latitude, $event->longitude);
        $this->cache->set($key, array_map(static fn (TransitStopDto $stop): array => $stop->jsonSerialize(), $stops), self::CACHE_TTL_SECONDS);

        return $stops;
    }

    /**
     * Essaie chaque provider jusqu'à ce qu'un fonctionne.
     * @return list<array{name: string, mode: string, lat: float, lng: float, lines: list<string>}>
     * @throws TransitException si aucun provider ne fonctionne
     */
    private function fetchFromProviders(float $lat, float $lng): array
    {
        if ($this->providers === []) {
            throw TransitException::unavailable('No transit provider configured');
        }

        $lastException = null;
        foreach ($this->providers as $provider) {
            try {
                $stops = $provider->stopsAround($lat, $lng);
                Log::info('Transit stops fetched', ['provider' => $provider::class, 'count' => count($stops)]);
                return $stops;
            } catch (TransitException $e) {
                Log::warning('Transit provider failed, trying next', ['provider' => $provider::class, 'reason' => $e->getMessage()]);
                $lastException = $e;
            }
        }

        throw $lastException ?? TransitException::unavailable('All transit providers failed');
    }
}
