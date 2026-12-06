<?php
declare(strict_types=1);

namespace App\Model\Route\Provider;

use App\Core\Clock;
use App\Core\Config;
use App\Core\HttpClient\HttpClient;
use App\Core\HttpClient\HttpClientException;
use App\Model\Route\GeoPoint;
use App\Model\Route\RouteDto;
use App\Model\Route\RouteException;
use App\Model\Route\RouteSectionDto;
use App\Model\Route\SectionType;
use App\Model\Route\TravelMode;
use DateTimeImmutable;

/** À pied, à vélo, en voiture : OSRM (un serveur par profil sur routing.openstreetmap.de). */
final class OsrmRoutePlanner implements RoutePlanner
{
    private const TIMEOUT_SECONDS = 6.0;

    private const SERVERS = ['walking' => 'routed-foot', 'cycling' => 'routed-bike', 'driving' => 'routed-car'];

    public function __construct(
        private readonly HttpClient $http,
        private readonly Config $config,
        private readonly Clock $clock,
    ) {
    }

    public function plan(TravelMode $mode, GeoPoint $from, GeoPoint $to, ?DateTimeImmutable $arriveBy): RouteDto
    {
        $server = self::SERVERS[$mode->value] ?? throw RouteException::unavailable("OSRM has no {$mode->value} profile");
        // Le segment "driving" est imposé par l'API OSRM ; le profil vient du serveur choisi.
        $url = sprintf('%s/%s/route/v1/driving/%.6F,%.6F;%.6F,%.6F?overview=simplified&geometries=geojson',
            $this->config->osrmUrl, $server, $from->lng, $from->lat, $to->lng, $to->lat);
        try {
            $response = $this->http->get($url, [], self::TIMEOUT_SECONDS);
        } catch (HttpClientException $e) {
            throw RouteException::unavailable($e->getMessage(), $e);
        }

        $json = $response->json();
        $code = is_array($json) ? ($json['code'] ?? null) : null;
        if (in_array($code, ['NoRoute', 'NoSegment'], true)) {
            throw RouteException::notFound();
        }
        $route = is_array($json) && $code === 'Ok' ? ($json['routes'][0] ?? null) : null;
        if (!$response->isSuccess() || !is_array($route)) {
            throw RouteException::unavailable("OSRM answered HTTP {$response->status}" . (is_string($code) ? " ($code)" : ''));
        }

        $duration = (int) round((float) ($route['duration'] ?? 0));
        $distance = (int) round((float) ($route['distance'] ?? 0));
        $departure = $this->clock->now();

        return new RouteDto($mode, $duration, $distance, $departure, $departure->modify("+$duration seconds"), 0, [
            new RouteSectionDto(SectionType::forStreet($mode), $duration, $distance, path: self::path($route['geometry']['coordinates'] ?? null)),
        ]);
    }

    /** @return list<array{float, float}> */
    private static function path(mixed $coordinates): array
    {
        $points = [];
        foreach (is_array($coordinates) ? $coordinates : [] as $point) {
            if (is_array($point) && is_numeric($point[0] ?? null) && is_numeric($point[1] ?? null)) {
                $points[] = [round((float) $point[1], 6), round((float) $point[0], 6)];
            }
        }
        return $points;
    }
}
