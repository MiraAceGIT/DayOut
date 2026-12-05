<?php
declare(strict_types=1);

namespace App\Model\Transit;

use App\Core\Orm\Connection;
use App\Model\Event\BoundingBox;
use App\Shared\Geo;
use PDOException;

/** Arrêts proches lus dans transit_stop_lines (référentiel IDFM importé par bin/import-transit-stops.php). */
final class LocalStopProvider implements TransitStopProvider
{
    public const RADIUS_METERS = 800;

    private const MODE_PRIORITY = ['metro', 'train', 'tram', 'bus'];

    public function __construct(private readonly Connection $db)
    {
    }

    /**
     * @return list<array{name: string, mode: string, lat: float, lng: float, lines: list<string>}>
     * @throws TransitException table absente ou sans arrêt autour : le provider suivant prend le relais
     */
    public function stopsAround(float $lat, float $lng): array
    {
        $box = BoundingBox::around($lat, $lng, self::RADIUS_METERS / 1000);
        try {
            $rows = $this->db->select(
                'SELECT stop_id, stop_name, line_code, mode, latitude, longitude FROM transit_stop_lines
                 WHERE latitude BETWEEN ? AND ? AND longitude BETWEEN ? AND ?',
                [$box->minLat, $box->maxLat, $box->minLng, $box->maxLng],
            );
        } catch (PDOException $e) {
            throw TransitException::unavailable('Local transit referential unavailable', $e);
        }

        $stops = [];
        foreach ($rows as $row) {
            $stopLat = (float) $row['latitude'];
            $stopLng = (float) $row['longitude'];
            if (Geo::distanceMeters($lat, $lng, $stopLat, $stopLng) > self::RADIUS_METERS) {
                continue;
            }
            $id = (string) $row['stop_id'];
            $stops[$id] ??= ['name' => (string) $row['stop_name'], 'mode' => (string) $row['mode'], 'lat' => $stopLat, 'lng' => $stopLng, 'lines' => []];
            $stops[$id]['mode'] = self::mainMode($stops[$id]['mode'], (string) $row['mode']);
            $stops[$id]['lines'][] = (string) $row['line_code'];
        }

        if ($stops === []) {
            throw TransitException::unavailable('No stop in the local transit referential');
        }
        return array_values($stops);
    }

    private static function mainMode(string $a, string $b): string
    {
        $rank = array_flip(self::MODE_PRIORITY);
        return ($rank[$b] ?? PHP_INT_MAX) < ($rank[$a] ?? PHP_INT_MAX) ? $b : $a;
    }
}
