<?php
declare(strict_types=1);

namespace App\Model\Route\Provider;

use App\Model\Route\GeoPoint;
use App\Model\Route\RouteDto;
use App\Model\Route\RouteException;
use App\Model\Route\RouteSectionDto;
use App\Model\Route\SectionType;
use App\Model\Route\TransitMode;
use App\Model\Route\TravelMode;
use DateTimeImmutable;
use DateTimeZone;

/** Itinéraire en transports en commun (endpoint /journeys de Navitia) traduit dans le modèle de DayOut. */
final class PrimRoutePlanner implements RoutePlanner
{
    private const NAVITIA_TIMEZONE = 'Europe/Paris';

    private const NAVITIA_DATETIME = 'Ymd\THis';

    public function __construct(private readonly PrimClient $prim)
    {
    }

    public function plan(TravelMode $mode, GeoPoint $from, GeoPoint $to, ?DateTimeImmutable $arriveBy): RouteDto
    {
        $query = ['from' => self::coords($from), 'to' => self::coords($to), 'count' => 1];
        if ($arriveBy !== null) {
            $query['datetime'] = $arriveBy->setTimezone(new DateTimeZone(self::NAVITIA_TIMEZONE))->format(self::NAVITIA_DATETIME);
            $query['datetime_represents'] = 'arrival';
        }

        $journey = $this->prim->get('/journeys', $query)['journeys'][0] ?? null;
        if (!is_array($journey)) {
            throw RouteException::notFound();
        }
        return self::toRoute($journey);
    }

    /** @param array<mixed> $journey */
    public static function toRoute(array $journey): RouteDto
    {
        $sections = [];
        foreach (is_array($journey['sections'] ?? null) ? $journey['sections'] : [] as $section) {
            $dto = is_array($section) ? self::toSection($section) : null;
            if ($dto !== null) {
                $sections[] = $dto;
            }
        }

        return new RouteDto(
            TravelMode::Transit,
            (int) ($journey['duration'] ?? 0),
            null,
            self::dateTime($journey['departure_date_time'] ?? null),
            self::dateTime($journey['arrival_date_time'] ?? null),
            (int) ($journey['nb_transfers'] ?? 0),
            $sections,
        );
    }

    /** @param array<mixed> $section */
    private static function toSection(array $section): ?RouteSectionDto
    {
        $duration = (int) ($section['duration'] ?? 0);
        $type = match ($section['type'] ?? null) {
            'street_network', 'crow_fly' => SectionType::Walk,
            'public_transport', 'on_demand_transport' => SectionType::Transit,
            'transfer' => SectionType::Transfer,
            'waiting' => SectionType::Wait,
            default => null,
        };
        if ($type === null || $duration <= 0) {
            return null;
        }

        $geojson = is_array($section['geojson'] ?? null) ? $section['geojson'] : [];
        $length = $geojson['properties'][0]['length'] ?? null;
        $common = [
            'distanceMeters' => is_numeric($length) ? (int) $length : null,
            'from' => self::placeName($section['from'] ?? null),
            'to' => self::placeName($section['to'] ?? null),
            'path' => self::path($geojson['coordinates'] ?? null),
        ];
        if ($type !== SectionType::Transit) {
            return new RouteSectionDto($type, $duration, ...$common);
        }

        $info = is_array($section['display_informations'] ?? null) ? $section['display_informations'] : [];
        $stops = is_array($section['stop_date_times'] ?? null) ? count($section['stop_date_times']) : 0;

        return new RouteSectionDto($type, $duration, ...$common + [
            'mode'      => self::transitMode((string) ($info['physical_mode'] ?? $info['commercial_mode'] ?? '')),
            'line'      => self::text($info['code'] ?? null),
            'color'     => self::color($info['color'] ?? null),
            'textColor' => self::color($info['text_color'] ?? null),
            'direction' => self::text($info['direction'] ?? null),
            'stopCount' => max(0, $stops - 1),
        ]);
    }

    /** `physical_mode` affiché par Navitia : « Métro », « RER », « Train Transilien », « Tramway », « Bus »… */
    private static function transitMode(string $physicalMode): ?TransitMode
    {
        $mode = mb_strtolower($physicalMode);
        return match (true) {
            str_contains($mode, 'métro') || str_contains($mode, 'metro') => TransitMode::Metro,
            str_contains($mode, 'rer') || str_contains($mode, 'train') => TransitMode::Train,
            str_contains($mode, 'tram') => TransitMode::Tram,
            str_contains($mode, 'bus') || str_contains($mode, 'navette') => TransitMode::Bus,
            default => null,
        };
    }

    /** Navitia attend longitude;latitude. */
    private static function coords(GeoPoint $point): string
    {
        return sprintf('%.6F;%.6F', $point->lng, $point->lat);
    }

    private static function placeName(mixed $place): ?string
    {
        if (!is_array($place)) {
            return null;
        }
        $embedded = $place[$place['embedded_type'] ?? ''] ?? null;
        return self::text(is_array($embedded) ? ($embedded['name'] ?? null) : null) ?? self::text($place['name'] ?? null);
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

    private static function color(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^[0-9A-Fa-f]{6}$/', $value) === 1 ? '#' . strtoupper($value) : null;
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    private static function dateTime(mixed $value): DateTimeImmutable
    {
        $zone = new DateTimeZone(self::NAVITIA_TIMEZONE);
        $parsed = is_string($value) ? DateTimeImmutable::createFromFormat(self::NAVITIA_DATETIME, $value, $zone) : false;
        return $parsed ?: new DateTimeImmutable('now', $zone);
    }
}
