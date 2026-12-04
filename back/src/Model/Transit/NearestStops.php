<?php
declare(strict_types=1);

namespace App\Model\Transit;

use App\Shared\Geo;

/** Arrêts les plus proches d'un point, à partir des données normalisées des providers. */
final class NearestStops
{
    public const LIMIT = 3;

    /** Vol d'oiseau -> trajet à pied : les rues ne vont pas tout droit. */
    private const DETOUR_FACTOR = 1.3;

    private const WALKING_METERS_PER_MINUTE = 75;

    private const MAX_LINES = 8;

    /**
     * @param list<array{name: string, mode: string, lat: float, lng: float, lines: list<string>}> $stops
     * @return list<TransitStopDto>
     */
    public static function from(array $stops, float $lat, float $lng, int $limit = self::LIMIT): array
    {
        $candidates = [];
        foreach ($stops as $stop) {
            $distance = Geo::distanceMeters($lat, $lng, $stop['lat'], $stop['lng']);
            $walking = (int) (round($distance * self::DETOUR_FACTOR / 10) * 10);
            $mode = TransitMode::tryFrom($stop['mode']);
            if ($mode === null) {
                continue;
            }

            $candidates[] = [
                'distance' => $distance,
                'stop' => new TransitStopDto(
                    $stop['name'],
                    $mode,
                    self::sortedLines($stop['lines']),
                    $stop['lat'],
                    $stop['lng'],
                    $walking,
                    max(1, (int) ceil($walking / self::WALKING_METERS_PER_MINUTE)),
                ),
            ];
        }

        usort($candidates, static fn (array $a, array $b): int => $a['distance'] <=> $b['distance']);

        // Un arrêt de bus a souvent un poteau par sens : on garde le plus proche, avec les lignes des deux.
        /** @var array<string, TransitStopDto> $byStop */
        $byStop = [];
        foreach ($candidates as ['stop' => $stop]) {
            $key = $stop->mode->value . '|' . mb_strtolower($stop->name);
            $byStop[$key] = isset($byStop[$key]) ? self::withLines($byStop[$key], [...$byStop[$key]->lines, ...$stop->lines]) : $stop;
        }

        return array_slice(array_values($byStop), 0, $limit);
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
