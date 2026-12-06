<?php
declare(strict_types=1);

namespace App\Model\Route;

use App\Core\Cache\FileCache;
use App\Core\Clock;
use App\Core\ErrorKind;
use App\Core\Log\Log;
use App\Model\Event\EventService;
use App\Model\Route\Provider\CircuitBreaker;
use App\Model\Route\Provider\OsrmRoutePlanner;
use App\Model\Route\Provider\PrimRoutePlanner;
use DateTimeImmutable;
use DateTimeZone;

final class RouteService
{
    /** Assez pour qu'un rechargement ou un changement d'onglet ne repaie pas un appel PRIM. */
    private const CACHE_TTL_SECONDS = 180;

    /** En deçà, viser l'heure de début donnerait un départ déjà passé : on part maintenant. */
    private const ARRIVE_BY_MIN_LEAD = '+1 hour';

    public function __construct(
        private readonly EventService $events,
        private readonly PrimRoutePlanner $transit,
        private readonly OsrmRoutePlanner $street,
        private readonly CircuitBreaker $circuit,
        private readonly FileCache $cache,
        private readonly Clock $clock,
    ) {
    }

    /**
     * @return list<RouteDto> le meilleur itinéraire (un seul pour l'instant)
     * @throws RouteException
     */
    public function toEvent(string $eventId, RouteQuery $query): array
    {
        $event = $this->events->findOne($eventId);
        if ($event->latitude === null || $event->longitude === null) {
            throw RouteException::locationMissing($eventId);
        }
        return [$this->between($query->mode, $query->from, new GeoPoint($event->latitude, $event->longitude), $event->startAt)];
    }

    /**
     * @param string $arriveForStartAt début (ISO 8601) de ce qui attend à l'arrivée : en transports, on vise cet horaire
     * @throws RouteException
     */
    public function between(TravelMode $mode, GeoPoint $from, GeoPoint $to, string $arriveForStartAt): RouteDto
    {
        $arriveBy = $this->arriveBy($arriveForStartAt);
        $key = sprintf('route:v2:%s:%.6F,%.6F:%.6F,%.6F:%s', $mode->value, $from->lat, $from->lng, $to->lat, $to->lng,
            $arriveBy?->getTimestamp() ?? 'now');
        $cached = $this->cache->get($key);
        if (is_array($cached)) {
            return RouteDto::fromArray($cached);
        }

        $route = $mode === TravelMode::Transit
            ? $this->circuit->call('prim', fn (): RouteDto => $this->planTransit($from, $to, $arriveBy))
            : $this->circuit->call('osrm', fn (): RouteDto => $this->street->plan($mode, $from, $to, null));
        Log::info('Route planned', ['mode' => $mode->value, 'arriveBy' => $arriveBy !== null]);

        $this->cache->set($key, json_decode(json_encode($route, JSON_THROW_ON_ERROR), true), self::CACHE_TTL_SECONDS);
        return $route;
    }

    /** Arriver pour le début de l'événement ; si PRIM n'a pas encore ses horaires, partir maintenant. */
    private function planTransit(GeoPoint $from, GeoPoint $to, ?DateTimeImmutable $arriveBy): RouteDto
    {
        try {
            return $this->transit->plan(TravelMode::Transit, $from, $to, $arriveBy);
        } catch (RouteException $e) {
            if ($arriveBy === null || $e->kind !== ErrorKind::NotFound) {
                throw $e;
            }
            return $this->transit->plan(TravelMode::Transit, $from, $to, null);
        }
    }

    private function arriveBy(string $startAt): ?DateTimeImmutable
    {
        $start = new DateTimeImmutable($startAt, new DateTimeZone('UTC'));
        return $start > $this->clock->now()->modify(self::ARRIVE_BY_MIN_LEAD) ? $start : null;
    }
}
