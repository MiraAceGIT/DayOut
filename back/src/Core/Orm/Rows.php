<?php
declare(strict_types=1);

namespace App\Core\Orm;

use LogicException;

final class Rows
{
    public static function keyBy(array $rows, string $key): array
    {
        $indexed = [];
        foreach ($rows as $row) {
            $indexed[self::keyOf($row, $key)] = $row;
        }
        return $indexed;
    }

    public static function groupBy(array $rows, string $key): array
    {
        $groups = [];
        foreach ($rows as $row) {
            $groups[self::keyOf($row, $key)][] = $row;
        }
        return $groups;
    }

    private static function keyOf(array $row, string $key): int|string
    {
        if (!array_key_exists($key, $row)) {
            throw new LogicException("Missing key '$key' in row");
        }
        $value = $row[$key];
        return is_int($value) ? $value : (string) $value;
    }
}
