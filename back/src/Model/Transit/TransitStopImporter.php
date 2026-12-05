<?php
declare(strict_types=1);

namespace App\Model\Transit;

use App\Core\Orm\Connection;
use RuntimeException;

/** Remplace transit_stop_lines par le CSV IDFM « arrets-lignes » (séparateur ;), en une transaction. */
final class TransitStopImporter
{
    public const SOURCE_URL = 'https://data.iledefrance-mobilites.fr/api/explore/v2.1/catalog/datasets/arrets-lignes/exports/csv?delimiter=%3B';

    private const COLUMNS = ['stop_id', 'id', 'stop_name', 'shortname', 'mode', 'stop_lat', 'stop_lon'];

    private const BATCH_SIZE = 500;

    public function __construct(private readonly Connection $db)
    {
    }

    /**
     * @param resource $csv
     * @return int lignes importées
     */
    public function import($csv): int
    {
        $header = fgetcsv($csv, null, ';', '"', '');
        if (!is_array($header)) {
            throw new RuntimeException('Empty CSV');
        }
        $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]);
        $index = array_flip(array_map('strval', $header));
        $missing = array_diff(self::COLUMNS, array_keys($index));
        if ($missing !== []) {
            throw new RuntimeException('Missing CSV columns: ' . implode(', ', $missing));
        }

        return $this->db->transaction(function (Connection $db) use ($csv, $index): int {
            $db->affecting('DELETE FROM transit_stop_lines', []);
            $count = 0;
            $batch = [];
            $seen = [];
            while (($fields = fgetcsv($csv, null, ';', '"', '')) !== false) {
                $row = $this->row($fields, $index);
                if ($row === null || isset($seen[$key = $row[0] . '|' . $row[1]])) {
                    continue;
                }
                $seen[$key] = true;
                $batch[] = $row;
                if (count($batch) === self::BATCH_SIZE) {
                    $count += $this->insert($db, $batch);
                    $batch = [];
                }
            }
            return $count + $this->insert($db, $batch);
        });
    }

    /**
     * @param list<string|null> $fields
     * @param array<string, int> $index
     * @return list<string|float>|null
     */
    private function row(array $fields, array $index): ?array
    {
        $get = static fn (string $column): string => trim((string) ($fields[$index[$column]] ?? ''));
        $mode = TransitMode::fromIdfm($get('mode'));
        $lat = $get('stop_lat');
        $lng = $get('stop_lon');
        if ($mode === null || $get('stop_id') === '' || $get('id') === '' || $get('stop_name') === ''
            || !is_numeric($lat) || !is_numeric($lng)) {
            return null;
        }
        return [$get('stop_id'), $get('id'), mb_substr($get('stop_name'), 0, 255), mb_substr($get('shortname'), 0, 64),
            $mode->value, round((float) $lat, 6), round((float) $lng, 6)];
    }

    /** @param list<list<string|float>> $batch */
    private function insert(Connection $db, array $batch): int
    {
        if ($batch === []) {
            return 0;
        }
        $placeholders = implode(',', array_fill(0, count($batch), '(?, ?, ?, ?, ?, ?, ?)'));
        $db->affecting(
            "INSERT INTO transit_stop_lines (stop_id, line_id, stop_name, line_code, mode, latitude, longitude) VALUES $placeholders",
            array_merge(...$batch),
        );
        return count($batch);
    }
}
