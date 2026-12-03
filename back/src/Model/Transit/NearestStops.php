<?php
declare(strict_types=1);

namespace App\Model\Transit;

use App\Shared\Geo;

/** Arrets les plus proches d'un point, a partir des elements renvoyes par Overpass. */
final class NearestStops
{
    public const LIMIT = 3;

    /** Vol d'oiseau -> trajet a pied : les rues ne vont pas tout droit. */
    private const DETOUR_FACTOR = 1.3;

    private const WALKING_METERS_PER_MINUTE = 75;

    private const MAX_LINES = 8;

    /**
     * @param list<mixed> $elements
     * @return list<TransitStopDto>
     */
    public static function from(array $elements, float $lat, float $lng, int $limit = self::LIMIT): array
    {
        $candidates = array_filter(array_map(static fn (mixed $e): ?array => self::candidate($e, $lat, $lng), $elements));
        usort($candidates, static fn (array $a, array $b): int => $a['distance'] <=> $b['distance']);

        // Un arret de bus a souvent un poteau par sens : on garde le plus proche, avec les lignes des deux.
        /** @var array<string, TransitStopDto> $byStop */
        $byStop = [];
        foreach ($candidates as ['stop' => $stop]) {
            $key = $stop->mode->value . '|' . mb_strtolower($stop->name);
            $byStop[$key] = isset($byStop[$key]) ? self::withLines($byStop[$key], [...$byStop[$key]->lines, ...$stop->lines]) : $stop;
        }

        return array_slice(array_values($byStop), 0, $limit);
    }

    /** @return array{stop: TransitStopDto, distance: float}|null */
    private static function candidate(mixed $element, float $lat, float $lng): ?array
    {
        if (!is_array($element) || !is_array($element['tags'] ?? null)) {
            return null;
        }
        $tags = array_filter($element['tags'], 'is_string');
        $name = trim($tags['name'] ?? '');
        $mode = TransitMode::fromTags($tags);
        $position = is_array($element['center'] ?? null) ? $element['center'] : $element;
        $stopLat = $position['lat'] ?? null;
        $stopLng = $position['lon'] ?? null;
        if ($name === '' || $mode === null || !is_numeric($stopLat) || !is_numeric($stopLng)) {
            return null;
        }
        $distance = Geo::distanceMeters($lat, $lng, (float) $stopLat, (float) $stopLng);
        $walking = (int) (round($distance * self::DETOUR_FACTOR / 10) * 10);

        return ['distance' => $distance, 'stop' => new TransitStopDto(
            $name,
            $mode,
            self::lines($tags['route_ref'] ?? ''),
            (float) $stopLat,
            (float) $stopLng,
            $walking,
            max(1, (int) ceil($walking / self::WALKING_METERS_PER_MINUTE)),
        )];
    }

    /** @return list<string> */
    private static function lines(string $routeRef): array
    {
        return self::sortedLines(array_values(array_filter(array_map('trim', explode(';', $routeRef)), static fn (string $l): bool => $l !== '')));
    }

    /** @param list<string> $lines */
    private static function withLines(TransitStopDto $stop, array $lines): TransitStopDto
    {
        return new TransitStopDto($stop->name, $stop->mode, self::sortedLines($lines), $stop->latitude, $stop->longitude,
            $stop->walkingDistanceMeters, $stop->walkingMinutes);
    }

    /**
     * @param list<string> $lines
     * @return list<string>
     */
    private static function sortedLines(array $lines): array
    {
        $lines = array_values(array_unique($lines));
        natsort($lines);

        return array_slice(array_values($lines), 0, self::MAX_LINES);
    }
}
