<?php
declare(strict_types=1);

namespace App\Model\School;

final class SchoolMapper
{
    public static function toDto(array $row): SchoolDto
    {
        return new SchoolDto(
            $row['id'],
            $row['name'],
            $row['short_name'],
            $row['email_domain'],
            $row['city'],
            isset($row['latitude']) ? (float) $row['latitude'] : null,
            isset($row['longitude']) ? (float) $row['longitude'] : null,
        );
    }

    /** @return list<SchoolDto> */
    public static function toDtos(array $rows): array
    {
        return array_map(self::toDto(...), array_values($rows));
    }
}
